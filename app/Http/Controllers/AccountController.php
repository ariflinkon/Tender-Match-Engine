<?php

namespace App\Http\Controllers;

use App\Modules\Admin\AuditLogger;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Companies\ExportCompany;
use App\Modules\Companies\Models\Company;
use App\Modules\Site\MainSite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** How this app looks to one person, and the data it keeps for them. Name, email and password belong to the geckox.net account. */
class AccountController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function edit(CurrentCompany $current): Response
    {
        return Inertia::render('settings/account', [
            'canExport' => in_array($current->get()?->pivot?->role, ['owner', 'manager'], true),
            'accountUrl' => MainSite::url('account'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->user()->update($request->validate(['locale' => 'required|in:bn,en', 'digits' => 'required|in:bn,en']));

        return back()->with('success', __('app.saved'));
    }

    public function export(ExportCompany $export, CurrentCompany $current): JsonResponse
    {
        abort_unless(in_array($current->get()->pivot->role, ['owner', 'manager'], true), 403);
        $this->audit->record('company.exported');

        return response()->json($export->run($current->get()), 200, ['Content-Disposition' => 'attachment; filename="company-data.json"'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Clears what this app keeps about the person and every company only they own. The geckox.net account and its invoices stay. */
    public function destroy(Request $request): HttpResponse
    {
        $user = $request->user();
        if (Str::lower(trim((string) $request->input('confirm'))) !== Str::lower($user->email)) {
            throw ValidationException::withMessages(['confirm' => __('app.confirm_email')]);
        }
        $owned = $user->companies()->wherePivot('role', 'owner')->get();
        if ($owned->contains(fn (Company $company): bool => $company->users()->count() > 1)) {
            throw ValidationException::withMessages(['confirm' => __('app.team_first')]);
        }
        $this->audit->record('account.deleted');
        DB::transaction(function () use ($user, $owned): void {
            foreach ($owned as $company) {
                app(ExportCompany::class)->erase($company);
            }
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->companies()->detach();
            foreach (['alert_rules', 'push_subscriptions', 'telegram_links', 'saved_filters', 'alert_deliveries'] as $table) {
                DB::table($table)->where('user_id', $user->id)->delete();
            }
            // The log points at this row, so it is emptied and not removed. Signing in again makes a new one.
            $user->forceFill(['geckox_id' => null, 'access' => null, 'access_checked_at' => null, 'name' => 'Deleted user', 'email' => 'deleted-'.$user->id.'@invalid.invalid', 'phone' => null, 'password' => Str::random(60), 'admin_role' => null,
                'suspended_at' => now(), 'email_verified_at' => null, 'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'remember_token' => null, 'calendar_version' => $user->calendar_version + 1])->save();
        });
        foreach ($owned as $company) {
            Storage::disk('local')->deleteDirectory('vault/'.$company->id);
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();

        return Inertia::location(MainSite::url('account'));
    }
}

<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use App\Modules\Admin\AuditLogger;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Companies\ExportCompany;
use App\Modules\Companies\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The user's own account: details, password, two-factor sign-in, devices, data export and deletion. */
class AccountController extends Controller
{
    use PasswordValidationRules;

    public function __construct(private AuditLogger $audit) {}

    public function edit(Request $request, CurrentCompany $current): Response
    {
        $user = $request->user();

        return Inertia::render('settings/account', [
            'twoFactor' => ['on' => $user->two_factor_confirmed_at !== null, 'started' => $user->two_factor_secret !== null],
            'devices' => DB::table('sessions')->where('user_id', $user->id)->latest('last_activity')->get()->map(fn ($row): array => [
                'agent' => mb_substr((string) $row->user_agent, 0, 160), 'ip' => $row->ip_address, 'current' => $row->id === $request->session()->getId(), 'at' => now()->setTimestamp($row->last_activity)->toIso8601String(),
            ]),
            'canExport' => in_array($current->get()?->pivot?->role, ['owner', 'manager'], true),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->merge(['email' => Str::lower((string) $request->input('email'))]);
        $data = $request->validate(['name' => 'required|string|max:250', 'email' => ['required', 'email', 'max:250', Rule::unique(User::class)->ignore($user->id)], 'locale' => 'required|in:bn,en', 'digits' => 'required|in:bn,en']);
        $user->fill($data);
        $changed = $user->isDirty('email');
        if ($changed) {
            $request->validate(['current_password' => $this->currentPasswordRules()]);
            $user->email_verified_at = null;
        }
        $user->save();
        if ($changed) {
            rescue(fn () => $user->sendEmailVerificationNotification());
        }

        return back()->with('success', __('app.saved'));
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate(['current_password' => $this->currentPasswordRules(), 'password' => $this->passwordRules()]);
        $request->user()->update(['password' => $data['password']]);
        $this->endOtherSessions($request);
        $this->audit->record('account.password_changed');

        return back()->with('success', __('app.saved'));
    }

    public function signOutOthers(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => $this->currentPasswordRules()]);
        $this->endOtherSessions($request);

        return back()->with('success', __('app.signed_out_others'));
    }

    public function export(ExportCompany $export, CurrentCompany $current): JsonResponse
    {
        abort_unless(in_array($current->get()->pivot->role, ['owner', 'manager'], true), 403);
        $this->audit->record('company.exported');

        return response()->json($export->run($current->get()), 200, ['Content-Disposition' => 'attachment; filename="company-data.json"'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Deletes the user and every company only they own. Payments and invoices stay, because accounts law needs them. */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => $this->currentPasswordRules()]);
        $user = $request->user();
        $owned = $user->companies()->wherePivot('role', 'owner')->get();
        if ($owned->contains(fn (Company $company): bool => $company->users()->count() > 1)) {
            throw ValidationException::withMessages(['current_password' => __('app.team_first')]);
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
            // Invoices point at this row, so it is emptied and not removed.
            $user->forceFill(['name' => 'Deleted user', 'email' => 'deleted-'.$user->id.'@invalid.invalid', 'phone' => null, 'password' => Str::random(60), 'admin_role' => null, 'suspended_at' => now(),
                'email_verified_at' => null, 'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'remember_token' => null])->save();
        });
        foreach ($owned as $company) {
            Storage::disk('local')->deleteDirectory('vault/'.$company->id);
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();

        return redirect()->route('home')->with('success', __('app.account_deleted'));
    }

    private function endOtherSessions(Request $request): void
    {
        DB::table('sessions')->where('user_id', $request->user()->id)->where('id', '!=', $request->session()->getId())->delete();
        // Remembered sign-ins on other devices stop working as well.
        $request->user()->forceFill(['remember_token' => Str::random(60)])->save();
    }
}

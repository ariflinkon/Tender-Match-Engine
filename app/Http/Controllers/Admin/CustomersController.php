<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\AuditLogger;
use App\Modules\Admin\Models\Announcement;
use App\Modules\Billing\Access;
use App\Modules\Companies\Completeness;
use App\Modules\Companies\ExportCompany;
use App\Modules\Companies\Models\Company;
use App\Modules\Site\Entitlements;
use App\Modules\Site\MainSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Companies that use the tool, for support. Orders, packages and licences are in the main admin of geckox.net. */
class CustomersController extends Controller
{
    public function index(Request $request): Response
    {
        $text = '%'.addcslashes((string) $request->query('q', ''), '%_\\').'%';

        return Inertia::render('admin/customers', [
            'q' => $request->query('q', ''),
            'rows' => Company::query()->with('subscription.plan')->withCount('users')->where(fn ($query) => $query->whereLike('name', $text)->orWhereLike('name_en', $text)->orWhereHas('users', fn ($users) => $users->whereLike('email', $text)->orWhereLike('phone', $text)))
                ->latest('id')->paginate(30)->withQueryString()->through(fn (Company $company): array => [...$company->only(['id', 'name', 'users_count']), 'plan' => $company->subscription?->plan->name, 'trial' => $company->subscription?->is_trial, 'ends_at' => $company->subscription?->ends_at?->toIso8601String(), 'suspended' => $company->suspended_at !== null]),
        ]);
    }

    public function show(Company $company, Access $access, Completeness $completeness): Response
    {
        return Inertia::render('admin/customer', [
            'company' => [...$company->only(['id', 'name', 'name_en']), 'suspended' => $company->suspended_at !== null, 'created_at' => $company->created_at->toIso8601String(), 'support_until' => $company->support_access_until?->isFuture() ? $company->support_access_until->toIso8601String() : null],
            'access' => $access->summary($company), 'completeness' => $completeness->of($company)['percent'],
            'users' => $company->users()->get()->map(fn (User $user): array => [...$user->only(['id', 'name', 'email', 'phone']), 'role' => $user->pivot->role, 'license' => $user->access['license'] ?? null, 'suspended' => $user->suspended_at !== null]),
            'licenses' => MainSite::url('panel'),
        ]);
    }

    /** Asks geckox.net again, for a customer who has just paid. */
    public function refresh(Company $company, Entitlements $entitlements): RedirectResponse
    {
        $owner = $company->users()->wherePivot('role', 'owner')->first();
        if ($owner !== null) {
            $entitlements->refresh($owner, now: true);
        }

        return back()->with('success', __('app.saved'));
    }

    public function suspend(Company $company, Request $request): RedirectResponse
    {
        $request->validate(['reason' => 'required|string|min:5|max:250']);
        $company->update(['suspended_at' => $company->suspended_at === null ? now() : null]);

        return back()->with('success', __('app.saved'));
    }

    public function suspendUser(User $user, Request $request): RedirectResponse
    {
        $request->validate(['reason' => 'required|string|min:5|max:250']);
        abort_if($user->admin_role !== null, 403);
        $user->forceFill(['suspended_at' => $user->suspended_at === null ? now() : null])->save();

        return back()->with('success', __('app.saved'));
    }

    /** Read-only, only while the customer's own consent is running, and logged each time. */
    public function support(Company $company, ExportCompany $export, AuditLogger $audit, Request $request): Response
    {
        abort_unless($company->support_access_until?->isFuture() === true, 403);
        $audit->record('support.viewed', [], $request->user('admin')->id, $company->id);

        return Inertia::render('admin/support', ['company' => $company->name, 'until' => $company->support_access_until->toIso8601String(), 'data' => $export->run($company)]);
    }

    public function content(): Response
    {
        return Inertia::render('admin/content', ['announcements' => Announcement::query()->latest('id')->limit(20)->get()]);
    }

    public function announce(Request $request): RedirectResponse
    {
        Announcement::query()->create([...$request->validate(['title' => 'required|string|max:200', 'body' => 'required|string|max:1000', 'ends_at' => 'nullable|date_format:Y-m-d|after:today']), 'starts_at' => now()]);

        return back()->with('success', __('app.saved'));
    }

    public function endAnnouncement(Announcement $announcement): RedirectResponse
    {
        $announcement->update(['ends_at' => now()]);

        return back();
    }
}

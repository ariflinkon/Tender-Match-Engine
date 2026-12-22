<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\AuditLogger;
use App\Modules\Admin\Models\Announcement;
use App\Modules\Admin\Models\ContentPage;
use App\Modules\Admin\Models\Setting;
use App\Modules\Billing\Access;
use App\Modules\Billing\Models\Coupon;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\PaymentGateway;
use App\Modules\Billing\Payments;
use App\Modules\Billing\Pricing;
use App\Modules\Companies\Completeness;
use App\Modules\Companies\ExportCompany;
use App\Modules\Companies\Models\Company;
use App\Modules\Licensing\LicenseProvider;
use App\Modules\Licensing\Models\LicenseLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Customers, billing and content. */
class CustomersController extends Controller
{
    public function index(Request $request): Response
    {
        $text = '%'.addcslashes((string) $request->query('q', ''), '%_\\').'%';

        return Inertia::render('admin/customers', [
            'q' => $request->query('q', ''),
            'rows' => Company::query()->with('subscription.plan')->withCount('users')->where(fn ($query) => $query->whereLike('name', $text)->orWhereLike('name_en', $text)->orWhereHas('users', fn ($users) => $users->whereLike('email', $text)->orWhereLike('phone', $text)))
                ->latest('id')->paginate(30)->withQueryString()->through(fn (Company $company): array => [...$company->only(['id', 'name', 'users_count']), 'plan' => $company->subscription?->plan->name, 'trial' => $company->subscription?->is_trial, 'ends_at' => $company->subscription?->ends_at?->toIso8601String(), 'suspended' => $company->suspended_at !== null]),
            'unverified' => User::query()->whereNull('email_verified_at')->whereNull('suspended_at')->latest('id')->limit(20)->get(['id', 'name', 'email', 'created_at']),
        ]);
    }

    public function show(Company $company, Access $access, Completeness $completeness): Response
    {
        return Inertia::render('admin/customer', [
            'company' => [...$company->only(['id', 'name', 'name_en']), 'suspended' => $company->suspended_at !== null, 'created_at' => $company->created_at->toIso8601String(), 'support_until' => $company->support_access_until?->isFuture() ? $company->support_access_until->toIso8601String() : null],
            'access' => $access->summary($company), 'completeness' => $completeness->of($company)['percent'],
            'users' => $company->users()->get()->map(fn (User $user): array => [...$user->only(['id', 'name', 'email', 'phone']), 'role' => $user->pivot->role, 'verified' => $user->email_verified_at !== null, 'suspended' => $user->suspended_at !== null]),
            'payments' => Payment::query()->with('plan:id,name')->where('company_id', $company->id)->latest('id')->get(['id', 'plan_id', 'months', 'amount', 'status', 'gateway', 'gateway_transaction_id', 'created_at']),
            'plans' => Plan::query()->orderBy('sort')->get(['id', 'name']), 'terms' => array_keys(Pricing::TERMS), 'license' => LicenseLink::query()->where('company_id', $company->id)->first(),
        ]);
    }

    public function extend(Company $company, Request $request): RedirectResponse
    {
        $data = $request->validate(['days' => 'required|integer|between:1,90', 'reason' => 'required|string|min:5|max:250']);
        $subscription = Subscription::query()->where('company_id', $company->id)->first();
        if ($subscription === null) {
            Subscription::query()->create(['company_id' => $company->id, 'plan_id' => Plan::query()->where('code', 'pro')->value('id'), 'is_trial' => true, 'starts_at' => now(), 'ends_at' => now()->addDays((int) $data['days'])]);
        } else {
            $subscription->update(['ends_at' => ($subscription->ends_at->isFuture() ? $subscription->ends_at : now())->addDays((int) $data['days'])]);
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

    /** For when email is not reaching someone and staff checked them another way. */
    public function verifyUser(User $user, Request $request): RedirectResponse
    {
        $request->validate(['reason' => 'required|string|min:5|max:250']);
        $user->forceFill(['email_verified_at' => now()])->save();

        return back()->with('success', __('app.saved'));
    }

    /** Read-only, only while the customer's own consent is running, and logged each time. */
    public function support(Company $company, ExportCompany $export, AuditLogger $audit, Request $request): Response
    {
        abort_unless($company->support_access_until?->isFuture() === true, 403);
        $audit->record('support.viewed', [], $request->user('admin')->id, $company->id);

        return Inertia::render('admin/support', ['company' => $company->name, 'until' => $company->support_access_until->toIso8601String(), 'data' => $export->run($company)]);
    }

    public function billing(PaymentGateway $gateway, LicenseProvider $licenses): Response
    {
        return Inertia::render('admin/billing', [
            'plans' => Plan::query()->with('features')->orderBy('sort')->get(), 'coupons' => Coupon::query()->latest('id')->get(), 'vat' => Setting::query()->find('vat_percent')?->value ?? 0,
            'payments' => Payment::query()->with(['plan:id,name', 'company:id,name', 'invoice:id,payment_id,number'])->latest('id')->paginate(30),
            'gateway' => ['name' => $gateway->name(), 'ready' => $gateway->isReady()], 'license_ready' => $licenses->isReady(),
            'mismatches' => LicenseLink::query()->with('company:id,name')->where('status', '!=', 'synced')->limit(50)->get(),
        ]);
    }

    public function savePlan(Plan $plan, Request $request): RedirectResponse
    {
        $data = $request->validate(['monthly_price' => 'required|numeric|between:1,1000000', 'active' => 'required|boolean', 'features' => 'required|array', 'features.*' => 'nullable|integer|between:0,100000']);
        $plan->update(['monthly_price' => $data['monthly_price'], 'active' => $data['active']]);
        foreach ($plan->features as $feature) {
            if (array_key_exists($feature->feature, $data['features'])) {
                $feature->update(['limit' => $data['features'][$feature->feature]]);
            }
        }

        return back()->with('success', __('app.saved'));
    }

    public function addCoupon(Request $request): RedirectResponse
    {
        $request->merge(['code' => Str::upper((string) $request->input('code'))]);
        Coupon::query()->create($request->validate(['code' => 'required|alpha_dash:ascii|max:40|unique:coupons,code', 'percent_off' => 'required|integer|between:1,90', 'max_uses' => 'nullable|integer|min:1', 'expires_at' => 'nullable|date_format:Y-m-d|after:today']));

        return back()->with('success', __('app.saved'));
    }

    public function endCoupon(Coupon $coupon): RedirectResponse
    {
        $coupon->update(['expires_at' => now()]);

        return back();
    }

    public function saveVat(Request $request): RedirectResponse
    {
        Setting::query()->updateOrCreate(['key' => 'vat_percent'], ['value' => (float) $request->validate(['vat' => 'required|numeric|between:0,50'])['vat']]);

        return back()->with('success', __('app.saved'));
    }

    /** Money received outside the gateway, such as a bank transfer. */
    public function recordPayment(Company $company, Request $request, Payments $payments): RedirectResponse
    {
        $data = $request->validate(['plan' => 'required|exists:plans,id', 'months' => ['required', Rule::in(array_keys(Pricing::TERMS))], 'reference' => 'required|string|max:100', 'reason' => 'required|string|min:5|max:250']);
        $owner = $company->users()->wherePivot('role', 'owner')->firstOrFail();
        $payment = $payments->create($company, $owner, Plan::query()->findOrFail($data['plan']), (int) $data['months'], null, 'manual');
        $payments->activate($payment, $data['reference']);

        return back()->with('success', __('app.saved'));
    }

    /** Records a refund that finance has already paid back. It does not move money. */
    public function refund(Payment $payment, Request $request, Payments $payments): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:500', 'end_access' => 'required|boolean']);
        abort_unless($payment->status === 'paid', 422);
        $payment->update(['status' => 'refunded', 'refunded_at' => now(), 'refund_note' => $data['reason']]);
        $payments->event($payment, 'refunded');
        if ($data['end_access']) {
            Subscription::query()->where('company_id', $payment->company_id)->where('ends_at', '>', now())->update(['ends_at' => now()]);
        }

        return back()->with('success', __('app.saved'));
    }

    public function content(): Response
    {
        return Inertia::render('admin/content', ['announcements' => Announcement::query()->latest('id')->limit(20)->get(), 'pages' => ContentPage::query()->orderBy('slug')->get()]);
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

    public function savePage(ContentPage $page, Request $request): RedirectResponse
    {
        $page->update($request->validate(['title' => 'required|string|max:200', 'body' => 'required|string|max:60000']));

        return back()->with('success', __('app.saved'));
    }

    public function setRole(User $user, Request $request): RedirectResponse
    {
        $data = $request->validate(['admin_role' => 'nullable|in:super_admin,support,data_editor,finance', 'reason' => 'required|string|min:5|max:250']);
        abort_if($user->is($request->user('admin')), 403);
        $user->forceFill(['admin_role' => $data['admin_role']])->save();

        return back()->with('success', __('app.saved'));
    }
}

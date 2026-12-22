<?php

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Admin\AuditLogger;
use App\Modules\Admin\Models\Setting;
use App\Modules\Alerts\AdminNotifier;
use App\Modules\Billing\Models\Coupon;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentEvent;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Companies\Models\Company;
use App\Modules\Licensing\SyncLicense;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Creates payments and turns a verified one into access, exactly once. */
final class Payments
{
    public function __construct(private PaymentGateway $gateway, private AuditLogger $audit, private AdminNotifier $admins) {}

    public function create(Company $company, User $user, Plan $plan, int $months, ?Coupon $coupon, ?string $gateway = null): Payment
    {
        $quote = Pricing::quote($plan, $months, $company->subscription()->with('plan')->first(), $coupon);
        $payment = Payment::query()->create([
            'company_id' => $company->id, 'user_id' => $user->id, 'plan_id' => $plan->id, 'coupon_id' => $coupon?->id, 'months' => $months,
            'amount' => $quote['total'], 'gateway' => $gateway ?? $this->gateway->name(), 'merchant_transaction_id' => 'TME'.now()->format('ymd').Str::upper(Str::random(14)),
        ]);
        $this->event($payment, 'created', $quote);

        return $payment;
    }

    /** Asks the gateway about a payment and acts on its answer. Safe to call any number of times. */
    public function check(Payment $payment): Payment
    {
        if ($payment->status !== 'pending') {
            return $payment;
        }
        $answer = $this->gateway->verify($payment);
        $payment->update(['checked_at' => now()]);
        if ($answer->status === 'pending') {
            return $payment;
        }
        if ($answer->status !== 'paid') {
            $payment->update(['status' => $answer->status]);
            $this->event($payment, $answer->status);

            return $payment;
        }
        $matches = $answer->merchantTransactionId === $payment->merchant_transaction_id && $answer->currency === $payment->currency && BigDecimal::of($answer->amount)->isEqualTo($payment->amount);
        if (! $matches) {
            $payment->update(['status' => 'failed']);
            $this->event($payment, 'mismatch', ['amount' => $answer->amount, 'currency' => $answer->currency]);
            $this->admins->send('পেমেন্টের তথ্য মেলেনি', "পেমেন্ট {$payment->merchant_transaction_id} যাচাইয়ে টাকার পরিমাণ বা আইডি মেলেনি। চালু করা হয়নি।", "payment:{$payment->id}");

            return $payment;
        }

        return $this->activate($payment, $answer->gatewayTransactionId);
    }

    public function activate(Payment $payment, string $gatewayTransactionId): Payment
    {
        $activated = DB::transaction(function () use ($payment, $gatewayTransactionId): bool {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->status !== 'pending') {
                return false;
            }
            $locked->update(['status' => 'paid', 'paid_at' => now(), 'gateway_transaction_id' => $gatewayTransactionId]);
            if ($locked->coupon_id !== null) {
                Coupon::query()->whereKey($locked->coupon_id)->increment('uses');
            }
            $this->extend($locked);
            $this->invoice($locked);
            $this->event($locked, 'paid');

            return true;
        });
        if ($activated) {
            $this->audit->record('billing.paid', ['payment' => $payment->id, 'amount' => $payment->amount], $payment->user_id, $payment->company_id);
            SyncLicense::dispatch($payment->company_id);
        }

        return $payment->refresh();
    }

    private function extend(Payment $payment): void
    {
        $current = Subscription::query()->with('plan')->where('company_id', $payment->company_id)->lockForUpdate()->first();
        $plan = $payment->plan;
        if ($current === null) {
            Subscription::query()->create(['company_id' => $payment->company_id, 'plan_id' => $plan->id, 'is_trial' => false, 'starts_at' => now(), 'ends_at' => now()->addMonthsNoOverflow($payment->months)]);

            return;
        }
        if (Pricing::isDowngrade($plan, $current)) {
            // The current plan runs out first, then the lower one starts.
            $current->update(['next_plan_id' => $plan->id, 'next_starts_at' => $current->next_starts_at ?? $current->ends_at, 'ends_at' => $current->ends_at->addMonthsNoOverflow($payment->months)]);

            return;
        }
        // An upgrade was credited for its unused days, so its term starts now. A renewal adds to the end.
        $from = $current->ends_at->isFuture() && ! Pricing::isUpgrade($plan, $current) ? $current->ends_at : now();
        $current->update(['plan_id' => $plan->id, 'next_plan_id' => null, 'next_starts_at' => null, 'is_trial' => false, 'starts_at' => now(), 'ends_at' => $from->addMonthsNoOverflow($payment->months)]);
    }

    /** Moves companies to the lower plan they already paid for. */
    public function applyPlanChanges(): void
    {
        Subscription::query()->whereNotNull('next_plan_id')->where('next_starts_at', '<=', now())->each(
            fn (Subscription $subscription) => $subscription->update(['plan_id' => $subscription->next_plan_id, 'next_plan_id' => null, 'next_starts_at' => null]),
        );
    }

    /** Payments the customer never came back from. */
    public function recheckPending(): void
    {
        if (! $this->gateway->isReady()) {
            return;
        }
        Payment::query()->where('status', 'pending')->where('gateway', $this->gateway->name())->whereBetween('created_at', [now()->subDays(3), now()->subMinutes(10)])
            ->where(fn ($query) => $query->whereNull('checked_at')->orWhere('checked_at', '<', now()->subMinutes(14)))->limit(20)->get()
            ->each(fn (Payment $payment) => rescue(fn () => $this->check($payment)));
    }

    private function invoice(Payment $payment): void
    {
        $rate = BigDecimal::of((string) (Setting::query()->find('vat_percent')?->value ?? 0));
        $total = BigDecimal::of($payment->amount);
        // Prices include VAT, so the tax is the part inside the total.
        $vat = $total->multipliedBy($rate)->dividedBy($rate->plus(100), 2, RoundingMode::HalfUp);
        $year = now('Asia/Dhaka')->format('Y');
        Invoice::query()->create([
            'company_id' => $payment->company_id, 'payment_id' => $payment->id, 'number' => sprintf('TME-%s-%06d', $year, $payment->id),
            'lines' => [['plan' => $payment->plan->name, 'months' => $payment->months, 'amount' => (string) $total]],
            'subtotal' => (string) $total->minus($vat), 'vat' => (string) $vat, 'total' => (string) $total, 'issued_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $data */
    public function event(?Payment $payment, string $kind, array $data = []): void
    {
        PaymentEvent::query()->create(['payment_id' => $payment?->id, 'kind' => $kind, 'data' => $data]);
    }
}

<?php

namespace App\Modules\Billing;

use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Models\UsageCounter;
use App\Modules\Companies\Models\Company;
use Illuminate\Support\Facades\DB;

/** What a company may do now. Every limit comes from the plan_features table. */
final class Access
{
    /** @return string trial, active, grace or read_only */
    public function state(Company $company): string
    {
        $subscription = $this->subscription($company);

        return match (true) {
            $subscription === null => 'read_only',
            $subscription->ends_at->isFuture() => $subscription->is_trial ? 'trial' : 'active',
            // The extra days are for paying customers. A trial ends when it ends.
            ! $subscription->is_trial && $subscription->ends_at->addDays(config('tender.grace_days'))->isFuture() => 'grace',
            default => 'read_only',
        };
    }

    public function canWrite(Company $company): bool
    {
        return $this->state($company) !== 'read_only';
    }

    /** Null means unlimited. A company without a plan gets 0. */
    public function limit(Company $company, string $feature): ?int
    {
        $row = $this->subscription($company)?->plan->features->firstWhere('feature', $feature);

        return $row === null ? 0 : $row->limit;
    }

    public function allows(Company $company, string $feature): bool
    {
        return $this->canWrite($company) && $this->limit($company, $feature) !== 0;
    }

    public function used(Company $company, string $feature): int
    {
        return (int) UsageCounter::query()->where(['company_id' => $company->id, 'feature' => $feature, 'period' => $this->period()])->value('used');
    }

    /** Takes one unit of a monthly allowance. False when none is left. */
    public function consume(Company $company, string $feature): bool
    {
        if (! $this->canWrite($company)) {
            return false;
        }
        $limit = $this->limit($company, $feature);
        $key = ['company_id' => $company->id, 'feature' => $feature, 'period' => $this->period()];
        UsageCounter::query()->insertOrIgnore($key + ['used' => 0]);

        return UsageCounter::query()->where($key)->when($limit !== null, fn ($query) => $query->where('used', '<', $limit))->update(['used' => DB::raw('used + 1')]) === 1;
    }

    /** @return array<string, mixed> */
    public function summary(Company $company): array
    {
        $subscription = $this->subscription($company);

        return [
            'state' => $this->state($company),
            'plan' => $subscription?->plan->name,
            'plan_code' => $subscription?->plan->code,
            'ends_at' => $subscription?->ends_at->toIso8601String(),
            'features' => $subscription?->plan->features->pluck('limit', 'feature') ?? [],
            'analyses_used' => $this->used($company, 'analyses'),
        ];
    }

    private function period(): string
    {
        return now('Asia/Dhaka')->format('Y-m');
    }

    /** Its own plan, or the plan of a sister company of the same owner when that plan covers several companies. */
    private function subscription(Company $company): ?Subscription
    {
        $own = $company->loadMissing('subscription.plan.features')->subscription;
        if ($own?->ends_at->isFuture()) {
            return $own;
        }
        $owner = DB::table('company_user')->where(['company_id' => $company->id, 'role' => 'owner'])->value('user_id');
        $shared = $owner === null ? null : Subscription::query()->with('plan.features')->where('ends_at', '>', now())
            ->whereIn('company_id', DB::table('company_user')->where(['user_id' => $owner, 'role' => 'owner'])->select('company_id'))
            ->whereHas('plan.features', fn ($query) => $query->where('feature', 'companies')->where(fn ($limit) => $limit->whereNull('limit')->orWhere('limit', '>', 1)))
            ->orderByDesc('ends_at')->first();

        return $shared ?? $own;
    }
}

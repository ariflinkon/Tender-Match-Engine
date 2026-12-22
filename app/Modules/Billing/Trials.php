<?php

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Companies\Models\Company;
use App\Support\Money;

/** One free trial per company, recognised by phone and BIN. */
final class Trials
{
    public static function binHash(?string $bin): ?string
    {
        $digits = preg_replace('/\D/', '', Money::toEnglishDigits((string) $bin));

        return $digits === '' ? null : hash_hmac('sha256', $digits, (string) config('app.key'));
    }

    public static function phone(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', Money::toEnglishDigits((string) $phone));

        return preg_match('/(1[3-9]\d{8})$/', $digits, $part) ? '0'.$part[1] : null;
    }

    public function start(Company $company, User $owner): bool
    {
        if (! $owner->hasVerifiedEmail() || $company->trial_used_at !== null || $this->usedBefore($company, $owner)) {
            return false;
        }
        $plan = Plan::query()->where('code', 'pro')->firstOrFail();
        Subscription::query()->create(['company_id' => $company->id, 'plan_id' => $plan->id, 'is_trial' => true, 'starts_at' => now(), 'ends_at' => now()->addDays(config('tender.trial_days'))]);
        $company->update(['trial_used_at' => now()]);

        return true;
    }

    /** A BIN added later can show that this company already had its trial. */
    public function recheck(Company $company): void
    {
        $subscription = $company->subscription()->first();
        if ($subscription?->is_trial && $subscription->ends_at->isFuture() && $this->binUsed($company)) {
            $subscription->update(['ends_at' => now()]);
        }
    }

    private function usedBefore(Company $company, User $owner): bool
    {
        $phoneUsed = Company::query()->whereKeyNot($company->id)->whereNotNull('trial_used_at')
            ->whereHas('users', fn ($query) => $query->where('company_user.role', 'owner')->where(fn ($same) => $same->where('users.id', $owner->id)->orWhere(fn ($other) => $other->whereNotNull('phone')->where('phone', $owner->phone))))->exists();

        return $phoneUsed || $this->binUsed($company);
    }

    private function binUsed(Company $company): bool
    {
        return $company->bin_hash !== null && Company::query()->whereKeyNot($company->id)->where('bin_hash', $company->bin_hash)->whereNotNull('trial_used_at')->exists();
    }
}

<?php

namespace App\Modules\Billing;

use App\Modules\Billing\Models\Coupon;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class Pricing
{
    /** Months to percent off. */
    public const TERMS = [1 => 0, 3 => 5, 6 => 10, 12 => 20];

    /** Discounted terms are rounded down to the nearest 10 taka. */
    public static function term(string $monthly, int $months): BigDecimal
    {
        $total = BigDecimal::of($monthly)->multipliedBy($months);
        $off = self::TERMS[$months];

        return $off === 0 ? $total->toScale(2, RoundingMode::HalfUp)
            : $total->multipliedBy(100 - $off)->dividedBy(1000, 0, RoundingMode::Down)->multipliedBy(10)->toScale(2);
    }

    /**
     * What to pay now. An upgrade takes off the unused part of the current paid plan.
     *
     * @return array{price: string, credit: string, discount: string, total: string}
     */
    public static function quote(Plan $plan, int $months, ?Subscription $current, ?Coupon $coupon): array
    {
        $price = self::term($plan->monthly_price, $months);
        $discount = $coupon === null ? BigDecimal::zero() : $price->multipliedBy($coupon->percent_off)->dividedBy(100, 2, RoundingMode::Down);
        $credit = self::isUpgrade($plan, $current) ? self::unused($current) : BigDecimal::zero();
        $total = BigDecimal::max(1, $price->minus($discount)->minus($credit))->toScale(0, RoundingMode::Up)->toScale(2);

        return ['price' => (string) $price, 'credit' => (string) $credit->toScale(2), 'discount' => (string) $discount->toScale(2), 'total' => (string) $total];
    }

    public static function isUpgrade(Plan $plan, ?Subscription $current): bool
    {
        return self::isPaid($current) && BigDecimal::of($plan->monthly_price)->isGreaterThan($current->plan->monthly_price);
    }

    public static function isDowngrade(Plan $plan, ?Subscription $current): bool
    {
        return self::isPaid($current) && BigDecimal::of($plan->monthly_price)->isLessThan($current->plan->monthly_price);
    }

    private static function isPaid(?Subscription $current): bool
    {
        return $current !== null && ! $current->is_trial && $current->ends_at->isFuture();
    }

    private static function unused(Subscription $current): BigDecimal
    {
        $days = max(0, (int) floor(now()->diffInDays($current->ends_at)));

        return BigDecimal::of($current->plan->monthly_price)->multipliedBy($days)->dividedBy(30, 2, RoundingMode::Down);
    }
}

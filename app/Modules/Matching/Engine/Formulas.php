<?php

namespace App\Modules\Matching\Engine;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/** The tender document formulas. Pure functions on decimals. */
final class Formulas
{
    /** Completion time in years. Anything under 12 months counts as one year. */
    public static function years(int $months): BigRational
    {
        return $months < 12 ? BigRational::one() : BigRational::ofFraction($months, 12);
    }

    /** (T / N) x E, with T and N in months. */
    public static function liquidAssets(BigDecimal $estimate, int $durationMonths, string $paymentMonths): BigDecimal
    {
        return self::taka(BigRational::of($estimate)->multipliedBy($paymentMonths)->dividedBy(max(1, $durationMonths)));
    }

    /** (E / N) x F, with N in years and at least 1. */
    public static function turnover(BigDecimal $estimate, int $durationMonths, string $factor): BigDecimal
    {
        return self::taka(BigRational::of($estimate)->dividedBy(self::years($durationMonths))->multipliedBy($factor));
    }

    /** (A x N x 1.25) - B. */
    public static function tenderCapacity(BigDecimal $bestYear, int $durationMonths, BigDecimal $commitments): BigDecimal
    {
        return self::taka(BigRational::of($bestYear)->multipliedBy(self::years($durationMonths))->multipliedBy('1.25')->minus($commitments));
    }

    public static function share(BigDecimal $amount, string $ratio): BigDecimal
    {
        return self::taka(BigRational::of($amount)->multipliedBy($ratio));
    }

    /** Tender security is at most 3% of the estimate, so this is a rough lower bound for it. */
    public static function estimateLowerBound(BigDecimal $security): BigDecimal
    {
        return self::taka(BigRational::of($security)->dividedBy('0.03'));
    }

    /**
     * Part of a running contract that falls within the next N years, spreading what is left evenly to its completion.
     */
    public static function commitmentWithin(BigDecimal $remaining, int $monthsLeft, int $windowMonths): BigDecimal
    {
        $window = max(12, $windowMonths);
        if ($monthsLeft <= $window) {
            return $remaining;
        }

        return self::taka(BigRational::of($remaining)->multipliedBy($window)->dividedBy($monthsLeft));
    }

    private static function taka(BigRational $value): BigDecimal
    {
        return $value->toScale(2, RoundingMode::HalfUp);
    }
}

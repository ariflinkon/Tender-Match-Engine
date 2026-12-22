<?php

namespace App\Modules\Estimates;

use App\Modules\Matching\Engine\Formulas;
use Brick\Math\BigDecimal;

/** Plan costs appear in taka or in lakh with nothing to say which. The tender security tells them apart. */
final class UnitResolver
{
    /** Security above 3% breaks the guidance and below 0.2% is not seen in practice. */
    private const LOWEST_SECURITY_SHARE = '0.002';

    /** Works packages under one lakh taka are not tendered, so a smaller figure must be in lakh. */
    private const SMALLEST_TAKA = 100_000;

    public static function resolve(BigDecimal $listed, ?BigDecimal $security): ?BigDecimal
    {
        $lakh = $listed->multipliedBy(100_000)->toScale(2);
        $taka = $listed->toScale(2);
        if ($security === null || $security->isZero()) {
            return $listed->isLessThan(self::SMALLEST_TAKA) ? $lakh : ($listed->isGreaterThanOrEqualTo(1_000_000) ? $taka : null);
        }
        $fits = fn (BigDecimal $value): bool => $value->isGreaterThanOrEqualTo(Formulas::estimateLowerBound($security)->multipliedBy('0.99'))
            && $value->multipliedBy(self::LOWEST_SECURITY_SHARE)->isLessThanOrEqualTo($security);

        return match ([$fits($taka), $fits($lakh)]) {
            [true, false] => $taka,
            [false, true] => $lakh,
            default => null,
        };
    }
}

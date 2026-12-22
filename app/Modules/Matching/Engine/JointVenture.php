<?php

namespace App\Modules\Matching\Engine;

use Brick\Math\BigDecimal;

/** Joint venture checks against the document's minimum shares. */
final class JointVenture
{
    /**
     * @param  array<string, mixed>  $jv
     * @return string|null why a joint venture is refused
     */
    public static function refusal(array $jv, ?BigDecimal $estimate): ?string
    {
        if (! ($jv['allowed'] ?? false)) {
            return 'not_permitted';
        }

        return isset($jv['min_estimate']) && $estimate !== null && $estimate->isLessThan($jv['min_estimate']) ? 'below_minimum_estimate' : null;
    }

    /**
     * One money requirement across partners. The first partner is the lead.
     *
     * @param  list<BigDecimal|null>  $values
     * @return array{total: string, total_ok: bool, partners: list<array{have: ?string, need: string, ok: bool}>, ok: bool}
     */
    public static function check(BigDecimal $required, array $values, string $leadPercent, string $otherPercent): array
    {
        $total = BigDecimal::zero();
        $partners = [];
        foreach ($values as $index => $value) {
            $need = Formulas::share($required, (string) BigDecimal::of($index === 0 ? $leadPercent : $otherPercent)->dividedByExact(100));
            $total = $total->plus($value ?? 0);
            $partners[] = [
                'have' => $value === null ? null : (string) $value,
                'need' => (string) $need,
                'ok' => $value !== null && $value->isGreaterThanOrEqualTo($need),
            ];
        }
        $totalOk = $total->isGreaterThanOrEqualTo($required);

        return [
            'total' => (string) $total, 'total_ok' => $totalOk, 'partners' => $partners,
            'ok' => $totalOk && ! in_array(false, array_column($partners, 'ok'), true),
        ];
    }

    /**
     * Business shares: the lead holds the most, every other partner holds at least the minimum, and all add up to 100.
     *
     * @param  list<string>  $shares
     * @return list<string> problems found
     */
    public static function shareProblems(array $shares, string $leadPercent, string $otherPercent): array
    {
        $problems = [];
        $values = array_map(BigDecimal::of(...), $shares);
        $total = array_reduce($values, fn (BigDecimal $sum, BigDecimal $share) => $sum->plus($share), BigDecimal::zero());
        if (! $total->isEqualTo(100)) {
            $problems[] = 'total';
        }
        foreach ($values as $index => $share) {
            if ($share->isLessThan($index === 0 ? $leadPercent : $otherPercent)) {
                $problems[] = $index === 0 ? 'lead_minimum' : 'partner_minimum';
            }
            if ($index > 0 && $share->isGreaterThan($values[0])) {
                $problems[] = 'lead_not_highest';
            }
        }

        return array_values(array_unique($problems));
    }
}

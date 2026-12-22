<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;

/** Reads and formats taka amounts. Amounts are decimals, never floats. */
final class Money
{
    private const UNITS = [
        'কোটি' => 10_000_000, 'crores' => 10_000_000, 'crore' => 10_000_000, 'cr' => 10_000_000,
        'লক্ষ' => 100_000, 'লাখ' => 100_000, 'lakhs' => 100_000, 'lakh' => 100_000, 'lacs' => 100_000, 'lac' => 100_000,
        'হাজার' => 1_000, 'thousand' => 1_000,
    ];

    public static function toEnglishDigits(string $text): string
    {
        return strtr($text, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }

    public static function toBanglaDigits(string $text): string
    {
        return strtr($text, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }

    /** "2.5 কোটি", "২ কোটি ৫০ লক্ষ", "250 lakh" and "2,50,00,000" all give 25000000. Null when unreadable. */
    public static function parse(?string $text): ?BigDecimal
    {
        $text = mb_strtolower(trim(self::toEnglishDigits((string) $text)));
        $text = trim(preg_replace('/(৳|\btk\.?|\bbdt\b|টাকা|মাত্র|\/-|\bonly\b|=)/u', ' ', $text) ?? '');
        $text = str_replace(',', '', $text);
        if ($text === '') {
            return null;
        }

        try {
            if (preg_match('/^\d+(\.\d+)?$/', $text)) {
                return BigDecimal::of($text);
            }
            $units = implode('|', array_keys(self::UNITS));
            if (! preg_match("/^(\d+(?:\.\d+)?\s*(?:$units)\.?\s*)+(\d+(?:\.\d+)?)?$/u", $text)) {
                return null;
            }
            preg_match_all("/(\d+(?:\.\d+)?)\s*($units)?/u", $text, $parts, PREG_SET_ORDER);
            $total = BigDecimal::zero();
            foreach ($parts as $part) {
                $total = $total->plus(BigDecimal::of($part[1])->multipliedBy(self::UNITS[$part[2] ?? ''] ?? 1));
            }

            return $total;
        } catch (MathException) {
            return null;
        }
    }

    /** South Asian grouping: 13333333 gives 1,33,33,333. */
    public static function group(BigDecimal|string|int $amount): string
    {
        $value = (string) BigDecimal::of($amount)->toScale(0, RoundingMode::HalfUp);
        $sign = str_starts_with($value, '-') ? '-' : '';
        $value = ltrim($value, '-');
        $head = substr($value, 0, -3);
        $tail = substr($value, -3);

        return $sign.($head === '' ? $tail : preg_replace('/\B(?=(\d{2})+$)/', ',', $head).','.$tail);
    }

    /** Short form such as "1.33 কোটি". */
    public static function compact(BigDecimal|string|int $amount, string $locale = 'bn'): string
    {
        $value = BigDecimal::of($amount);
        [$divisor, $unit] = match (true) {
            $value->abs()->isGreaterThanOrEqualTo(10_000_000) => [10_000_000, $locale === 'bn' ? 'কোটি' : 'crore'],
            $value->abs()->isGreaterThanOrEqualTo(100_000) => [100_000, $locale === 'bn' ? 'লাখ' : 'lakh'],
            default => [1, ''],
        };
        if ($divisor === 1) {
            return self::group($value);
        }
        $short = (string) $value->dividedBy($divisor, 2, RoundingMode::HalfUp);

        return rtrim(rtrim($short, '0'), '.').' '.$unit;
    }
}

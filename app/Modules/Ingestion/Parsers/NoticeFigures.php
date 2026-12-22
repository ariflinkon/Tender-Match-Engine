<?php

namespace App\Modules\Ingestion\Parsers;

use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * Reads the figures printed in a notice's eligibility text: turnover, liquid assets, a similar contract, capacity and years of experience.
 * A figure that appears with two different values is left out, because the reader could not tell which one applies.
 */
final class NoticeFigures
{
    private const WORDS = [
        'turnover' => 'turn\s*-?\s*over|টার্ন\s*ওভার',
        'liquid_assets' => 'liquid\s+assets?|liquidity|working\s+capital|credit\s+(?:line|facilit(?:y|ies))|line\s+of\s+credit|তারল্য|তরল\s+সম্পদ',
        'capacity' => '(?:tender(?:er)?|bid(?:der)?)(?:\W?s)?\s+capacity|টেন্ডার\s+সক্ষমতা',
        'similar_contract' => 'similar(?:\s+(?:nature|type|works?|contracts?|kind))?|completed\s+(?:at\s+least|minimum|works?|contracts?)|contracts?\s+of|সমজাতীয়|একই\s+ধরনের',
        'experience_years' => '(?:general|overall|minimum|construction)\s+(?:construction\s+)?experience|years?\W{0,3}(?:\s+of)?(?:\s+\w+){0,2}\s+experience|experience|অভিজ্ঞতা',
    ];

    private const UNIT = 'crores?|lakhs?|lacs?|কোটি|লক্ষ|লাখ';

    /** Smaller amounts are never a company requirement; they are misread numbers. */
    private const SMALLEST = 10_000;

    /** @return list<array{key: string, value: string, excerpt: string}> */
    public static function read(?string $text): array
    {
        $text = self::plain((string) $text);
        $found = [];
        foreach (self::sentences($text) as $sentence) {
            foreach (self::windows($sentence) as [$key, $after, $before]) {
                $value = $key === 'experience_years' ? self::years($after) ?? self::years($before) : self::amount($after, false) ?? self::amount($before, true);
                if ($value !== null) {
                    $found[$key][$value] ??= trim(mb_substr($sentence, 0, 200));
                }
            }
        }
        $figures = [];
        foreach (array_keys(self::WORDS) as $key) {
            if (count($found[$key] ?? []) === 1) {
                $value = (string) array_key_first($found[$key]);
                $figures[] = ['key' => $key, 'value' => $value, 'excerpt' => $found[$key][$value]];
            }
        }

        return $figures;
    }

    private static function plain(string $text): string
    {
        $text = preg_replace('/\s+/u', ' ', Money::toEnglishDigits($text)) ?? '';
        // "4.00 (Four) lakh" reads as "4.00 lakh", and "1.5 million" as "15 lakh".
        $text = preg_replace('/(\d)\s*\([^()\d]{2,60}\)\s*(?=(?:'.self::UNIT.'|million|years?|বছর)\b)/iu', '$1 ', $text) ?? $text;

        return preg_replace_callback('/(\d[\d,]*(?:\.\d+)?)\s*(?:million|mn)\b/iu', function (array $part): string {
            try {
                return BigDecimal::of(str_replace(',', '', $part[1]))->multipliedBy(10).' lakh';
            } catch (MathException) {
                return $part[0];
            }
        }, $text) ?? $text;
    }

    /** @return list<string> */
    private static function sentences(string $text): array
    {
        // A full stop ends a sentence, but not the one in "Tk. 5", "No. 3" or "5.00".
        $parts = preg_split('/;|।|(?<!\bTk)(?<!\bNo)(?<!\bNos)(?<!\bRs)\.\s+(?=\D)|(?<=\s)(?=\(?(?:[a-h]|i{1,3}|iv|vi{0,3})\)\s)|(?<=\s)(?=\d{1,2}[.)]\s+[A-Z])/u', $text) ?: [];

        return array_values(array_filter(array_map(trim(...), $parts), fn (string $part): bool => $part !== ''));
    }

    /**
     * What follows each keyword up to the next kind of requirement, and what stands before it.
     *
     * @return list<array{string, string, string}>
     */
    private static function windows(string $sentence): array
    {
        $marks = [];
        foreach (self::WORDS as $key => $pattern) {
            preg_match_all("/$pattern/iu", $sentence, $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[0] as [$word, $offset]) {
                $marks[] = [$key, $offset, $offset + strlen($word)];
            }
        }
        usort($marks, fn (array $a, array $b): int => $a[1] <=> $b[1]);
        // "Experience in similar works of Tk 5 lakh" is about the contract; the years stand beside "experience" either way.
        $windows = [];
        $from = 0;
        foreach ($marks as $index => [$key, $start, $end]) {
            $next = strlen($sentence);
            foreach (array_slice($marks, $index + 1) as [$other, $position]) {
                if ($other !== $key && $position >= $end) {
                    $next = $position;
                    break;
                }
            }
            $windows[] = [$key, substr($sentence, $end, $next - $end), substr($sentence, $from, $end - $from)];
            if (($marks[$index + 1][0] ?? $key) !== $key) {
                $from = $end;
            }
        }

        return $windows;
    }

    private static function amount(string $text, bool $last): ?string
    {
        $unit = self::UNIT;
        preg_match_all("/(?:Tk\.?|BDT|Taka|টাকা|৳)\s*[:.]?\s*(\d[\d,]*(?:\.\d+)?(?:\s*(?:$unit)(?![a-z]))?)|(\d[\d,]*(?:\.\d+)?\s*(?:$unit)(?![a-z]))|(\d[\d,]{4,}(?:\.\d+)?)\s*(?:\/-|\/=|Taka|Tk|BDT|টাকা)/iu", $text, $matches, PREG_SET_ORDER);
        foreach ($last ? array_reverse($matches) : $matches as $match) {
            $amount = Money::parse(trim(end($match)));
            if ($amount !== null && $amount->isGreaterThanOrEqualTo(self::SMALLEST)) {
                return (string) $amount->strippedOfTrailingZeros();
            }
        }

        return null;
    }

    /** "3 years of experience", but not "within the last 5 years". */
    private static function years(string $text): ?string
    {
        preg_match_all('/(?<!\d)(\d{1,2})\s*(?:years?|yrs?|বছর|বৎসর)/iu', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($matches as $match) {
            $before = substr($text, 0, $match[1][1]);
            if ((int) $match[1][0] > 0 && ! preg_match('/(?:last|past|previous|preceding|recent|within|during|গত|বিগত)\s*(?:the\s+)?(?:last\s+)?$/iu', $before)) {
                return (string) (int) $match[1][0];
            }
        }

        return null;
    }
}

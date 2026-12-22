<?php

namespace App\Modules\Documents;

use App\Support\Money;

/** Reads requirements from Tender Data Sheet text by clause number. It only suggests: the user confirms every value. */
final class TdsParser
{
    private const EXCERPT = 400;

    private const SECTION = 2500;

    /** @param list<string> $types */
    public static function detect(string $text, array $types): ?string
    {
        $counts = [];
        foreach ($types as $type) {
            // "e-PW3" is also the start of "e-PW3A", so a following letter rules it out.
            $counts[$type] = preg_match_all('/e\s*-\s*PW\s*'.preg_quote(substr($type, 4), '/').'(?![a-z0-9])/iu', $text);
        }
        arsort($counts);

        return $counts !== [] && reset($counts) > 0 ? (string) array_key_first($counts) : null;
    }

    /**
     * @param  list<array{page: int, text: string}>  $pages
     * @param  list<array{key: string, clause: string, type: string}>  $fields
     * @return list<array{key: string, clause: string, type: string, value: ?string, excerpt: ?string, page: ?int, confidence: string}>
     */
    public static function parse(array $pages, array $fields): array
    {
        $text = '';
        $starts = [];
        foreach ($pages as $page) {
            $starts[strlen($text)] = $page['page'];
            $text .= Money::toEnglishDigits(preg_replace('/\s+/u', ' ', $page['text']) ?? '').' ';
        }

        return array_map(function (array $field) use ($text, $starts): array {
            $found = self::section($text, $field['clause']);
            $value = $found === null ? null : self::read($found['text'], $field['type']);
            $page = null;
            foreach ($starts as $start => $number) {
                $page = $found !== null && $start <= $found['offset'] ? $number : $page;
            }

            return [...$field, 'clause' => 'ITT '.$field['clause'],
                'value' => $value['value'] ?? null, 'confidence' => $value['confidence'] ?? 'low',
                'excerpt' => $found === null ? null : mb_substr($found['text'], 0, self::EXCERPT), 'page' => $page];
        }, $fields);
    }

    /** @return array{text: string, offset: int}|null the longest run of text that starts at the clause number */
    private static function section(string $text, string $clause): ?array
    {
        preg_match('/^(\d+)\.(\d+)(?:\((\w)\))?$/', $clause, $part);
        $number = 'ITT\s*(?:Sub-?\s*)?(?:Clause\s*)?'.$part[1].'\s*\.\s*'.$part[2];
        $anchor = '/'.$number.(isset($part[3]) ? '\s*\(\s*'.$part[3].'\s*\)' : '(?!\d)').'/iu';
        if (! preg_match_all($anchor, $text, $matches, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $best = null;
        foreach ($matches[0] as [$match, $offset]) {
            $body = mb_strcut($text, $offset, self::SECTION);
            // The section ends at the next clause number.
            if (preg_match('/ITT\s*(?:Sub-?\s*)?(?:Clause\s*)?\d+\s*\.\s*\d+/iu', $body, $next, PREG_OFFSET_CAPTURE, strlen($match))) {
                $body = substr($body, 0, $next[0][1]);
            }
            if ($best === null || strlen($body) > strlen($best['text'])) {
                $best = ['text' => trim($body), 'offset' => $offset];
            }
        }

        return $best;
    }

    /** @return array{value: string, confidence: string}|null */
    private static function read(string $text, string $type): ?array
    {
        if ($type === 'list') {
            $body = trim(preg_replace('/^ITT[^)]*?\d+\s*\.\s*\d+(\s*\(\s*\w\s*\))?/iu', '', $text) ?? '');

            return $body === '' ? null : ['value' => mb_substr($body, 0, 600), 'confidence' => 'low'];
        }
        $units = 'crores?|lakhs?|lacs?|কোটি|লক্ষ|লাখ';
        $pattern = match ($type) {
            'money' => "/(?:Tk\.?|BDT|Taka|টাকা|৳)\s*[:.]?\s*(\d[\d,]*(?:\.\d+)?(?:\s*(?:$units))?)|(\d[\d,]*(?:\.\d+)?\s*(?:$units))|(\d[\d,]{4,}(?:\.\d+)?)\s*(?:\/-|Taka|টাকা)/iu",
            'years' => '/(\d{1,2})\s*(?:\([^)]{1,20}\)\s*)?(?:years?|yrs?|বছর|বৎসর)/iu',
            'count' => '/(\d{1,2})\s*(?:\([^)]{1,20}\)\s*)?(?:nos?\.?|numbers?|contracts?|টি|works?\b)/iu',
        };
        preg_match_all($pattern, $text, $matches, PREG_SET_ORDER);
        $values = [];
        foreach ($matches as $match) {
            $raw = trim(end($match));
            $value = $type === 'money' ? Money::parse($raw)?->__toString() : (string) (int) $raw;
            if ($value !== null && $value !== '0') {
                $values[] = $value;
            }
        }
        $values = array_values(array_unique($values));

        return $values === [] ? null : ['value' => $values[0], 'confidence' => count($values) === 1 ? 'high' : 'low'];
    }
}

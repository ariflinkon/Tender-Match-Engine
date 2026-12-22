<?php

namespace App\Modules\Ingestion\Parsers;

use App\Modules\Ingestion\ParseFailed;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DOMXPath;

/**
 * One tender notice. Values are found by the label beside them, never by position.
 * The names, addresses and phone numbers of officials are never read.
 */
final class NoticeParser
{
    public const VERSION = 3;

    /** Consultant and quotation notices word some labels differently, so each field lists what it may be called. */
    private const LABELS = [
        'ministry' => ['ministry'],
        'division' => ['division'],
        'organisation' => ['organization'],
        'office' => ['procuring entity name'],
        'district_text' => ['procuring entity district'],
        'nature' => ['procurement nature'],
        'procurement_type' => ['procurement type'],
        'reference' => ['invitation reference no.', 'pps no.', 'reoi no.', 'rfp no.'],
        'status' => ['tender/proposal status'],
        'app_id' => ['app id'],
        'external_id' => ['tender/proposal id'],
        'method_label' => ['procurement method'],
        'package' => ['tender/proposal package no. and description'],
        'category' => ['category'],
        'published_at' => ['scheduled tender/proposal publication date and time', 'pps publication date and time'],
        'document_last_sale_at' => ['tender/proposal document last selling / downloading date and time', 'document last selling / downloading date and time'],
        'meeting_at' => ['pre - tender/proposal meeting start date and time'],
        'closes_at' => ['tender/proposal closing date and time', 'pps closing date and time', 'closing date and time'],
        'opens_at' => ['tender/proposal opening date and time', 'pps opening date and time', 'opening date and time'],
        'security_last_at' => ['last date and time for tender/proposal security submission'],
        'eligibility' => ['eligibility of tenderer', 'eligibility of consultant'],
        'description' => ['brief description of works', 'brief description of goods and related service', 'brief description of assignment'],
        'document_price' => ['tender/proposal document price (in bdt)', 'pps document price (in bdt)'],
        'valid_until' => ['tender/proposal valid up to', 'proposal valid up to'],
    ];

    private const REQUIRED = ['external_id', 'nature', 'status', 'office', 'method_label', 'package', 'closes_at'];

    /** @return array<string, mixed> */
    public static function parse(string $html, string $expectedId): array
    {
        $xpath = Html::xpath($html);
        $cells = self::cells($xpath);
        $value = function (string $field) use ($cells) {
            foreach (self::LABELS[$field] as $label) {
                if (isset($cells[$label])) {
                    return $cells[$label];
                }
            }

            return null;
        };
        foreach (self::REQUIRED as $field) {
            if ($value($field) === null || Html::text($value($field)) === '') {
                throw new ParseFailed("The notice has no $field");
            }
        }
        $text = fn (string $field, int $limit = 250): ?string => ($found = Html::text($value($field), $limit)) === '' ? null : $found;
        if ($text('external_id') !== $expectedId) {
            throw new ParseFailed('The notice is for another tender');
        }
        $time = fn (string $field): ?CarbonImmutable => $text($field) === null ? null : Html::requireTime($text($field), $field);

        $status = Html::status((string) $text('status'));
        $package = Html::pieces($value('package'));
        $packageNo = array_shift($package) ?? throw new ParseFailed('The notice has no package number');
        $title = trim(implode(' ', $package)) ?: $text('description', 1000) ?? $packageNo;
        $lots = self::lots($xpath);
        $securities = array_filter(array_column($lots, 'security_amount'), fn (?string $amount): bool => $amount !== null);

        return [
            'external_id' => $expectedId,
            'reference' => $text('reference'),
            'status' => $status['status'],
            'nature' => $text('nature', 60),
            'procurement_type' => $text('procurement_type', 20),
            'method' => Html::method($text('method_label', 120)),
            'method_label' => $text('method_label', 120),
            'title' => mb_substr($title, 0, 1000),
            'ministry' => $text('ministry'),
            'division' => $text('division'),
            'organisation' => $text('organisation'),
            'office' => $text('office'),
            'district_text' => $text('district_text', 80),
            'app_id' => preg_match('/^\d+$/', $text('app_id') ?? '') ? $text('app_id') : null,
            'package_no' => mb_substr($packageNo, 0, 250),
            'category' => $text('category', 3000),
            'published_at' => $time('published_at'),
            'document_last_sale_at' => $time('document_last_sale_at'),
            'meeting_at' => $time('meeting_at'),
            'closes_at' => $time('closes_at'),
            'opens_at' => $time('opens_at'),
            'security_last_at' => $time('security_last_at'),
            'valid_until' => $text('valid_until') === null ? null : Html::date($text('valid_until')),
            // A short excerpt only. The full text stays on the official page.
            'eligibility_excerpt' => self::withoutContacts($text('eligibility', 600)),
            // The figures come from the whole text, which is not kept.
            'notice_figures' => array_map(fn (array $figure): array => ['excerpt' => self::withoutContacts($figure['excerpt'])] + $figure, NoticeFigures::read(Html::blocks($value('eligibility')))) ?: null,
            'document_price' => self::money($text('document_price')),
            // Bids are per lot, so the first lot stands for a multi-lot tender only when there is one.
            'security_amount' => count($lots) === 1 ? (array_values($securities)[0] ?? null) : null,
            'duration_months' => self::months($lots),
            'amendment_no' => max($status['amendment_no'], self::amendment($xpath)),
            'lots' => $lots,
        ];
    }

    /** @return array<string, \DOMElement> label text to the cell after it */
    private static function cells(DOMXPath $xpath): array
    {
        $cells = [];
        foreach ($xpath->query('//td[contains(concat(" ", normalize-space(@class), " "), " ff ")]') as $label) {
            $name = implode(' ', Html::pieces($label));
            $name = trim(preg_replace(['/\s+/', '/\s*:\s*$/'], [' ', ''], mb_strtolower($name)) ?? '');
            // The page joins two words where it breaks a line.
            $name = trim($name);
            $next = $xpath->query('following-sibling::td[1]', $label)->item(0);
            if ($next !== null && ! isset($cells[$name])) {
                $cells[$name] = $next;
            }
        }

        return $cells;
    }

    /** @return list<array<string, ?string>> */
    private static function lots(DOMXPath $xpath): array
    {
        $table = $xpath->query('//table[.//th[contains(., "Identification of Lot")]]')->item(0);
        if ($table === null) {
            return [];
        }
        $columns = [];
        foreach ($xpath->query('.//th', $table) as $index => $heading) {
            $name = mb_strtolower(Html::text($heading));
            $key = match (true) {
                str_contains($name, 'lot no') => 'lot_no',
                str_contains($name, 'identification') => 'title',
                str_contains($name, 'location') => 'location',
                str_contains($name, 'security') => 'security_amount',
                str_contains($name, 'start date') => 'starts_on',
                str_contains($name, 'completion date') => 'completes_on',
                default => null,
            };
            if ($key !== null) {
                $columns[$index] = $key;
            }
        }
        $lots = [];
        foreach ($xpath->query('.//tr[td]', $table) as $row) {
            $cells = $xpath->query('./td', $row);
            $lot = ['lot_no' => '', 'title' => '', 'location' => null, 'security_amount' => null, 'starts_on' => null, 'completes_on' => null];
            foreach ($columns as $index => $key) {
                $text = Html::text($cells->item($index), $key === 'title' ? 1000 : 250);
                $lot[$key] = match ($key) {
                    'security_amount' => self::money($text),
                    'starts_on', 'completes_on' => Html::date($text),
                    'lot_no' => mb_substr($text, 0, 20),
                    default => $text,
                };
            }
            if ($lot['title'] !== '') {
                $lots[] = $lot;
            }
        }

        return $lots;
    }

    /** @param list<array<string, ?string>> $lots */
    private static function months(array $lots): ?int
    {
        if (count($lots) !== 1 || $lots[0]['starts_on'] === null || $lots[0]['completes_on'] === null) {
            return null;
        }
        $days = CarbonImmutable::parse($lots[0]['starts_on'])->diffInDays(CarbonImmutable::parse($lots[0]['completes_on']));

        return $days > 0 ? max(1, (int) round($days / 30.44)) : null;
    }

    private static function amendment(DOMXPath $xpath): int
    {
        $highest = 0;
        foreach ($xpath->query('//*[contains(text(), "Amendment / Corrigendum No.")]') as $node) {
            if (preg_match('/No\.\s*:\s*(\d+)/', Html::text($node), $part)) {
                $highest = max($highest, (int) $part[1]);
            }
        }

        return $highest;
    }

    private static function money(?string $text): ?string
    {
        $amount = Money::parse($text);

        return $amount === null ? null : (string) $amount;
    }

    /** Notices sometimes print a phone number or email in the eligibility text. */
    private static function withoutContacts(?string $text): ?string
    {
        return $text === null ? null : preg_replace(['/[\w.+-]+@[\w-]+\.[\w.]+/', '/(?:\+?88)?0\d[\d\- ]{7,12}\d/'], '…', $text);
    }
}

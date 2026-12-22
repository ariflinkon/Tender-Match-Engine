<?php

namespace App\Modules\Ingestion;

use App\Modules\Estimates\EstimateResolver;
use App\Modules\Ingestion\Models\ParseFailure;
use App\Modules\Ingestion\Models\RawPage;
use App\Modules\Ingestion\Parsers\Html;
use App\Modules\Ingestion\Parsers\NoticeParser;
use App\Modules\Tenders\TenderWriter;
use App\Support\Money;

/** The backup source: files an admin saved from public pages in their own browser, or a CSV they prepared. */
final class ManualImport
{
    private const COLUMNS = ['external_id', 'title', 'office', 'district_text', 'method', 'published_at', 'closes_at', 'security_amount', 'app_id', 'package_no', 'duration_months'];

    public function __construct(private TenderWriter $writer, private EstimateResolver $estimates) {}

    public function notice(string $html): int
    {
        if (! preg_match('/Tender\/Proposal ID\s*:\s*<\/td>\s*<td[^>]*>\s*(\d+)/i', $html, $part)) {
            throw new ParseFailed('No tender ID found in this page');
        }
        $this->save(NoticeParser::parse($html, $part[1]));

        return 1;
    }

    /** Dates in the CSV look like 21-Dec-2026 23:00, in Bangladesh time. */
    public function csv(string $content): int
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, preg_replace('/^\x{FEFF}/u', '', $content) ?? '');
        rewind($stream);
        $header = array_map(trim(...), fgetcsv($stream, escape: '') ?: []);
        if (array_diff(['external_id', 'title', 'office', 'closes_at'], $header) !== []) {
            throw new ParseFailed('The first row must name these columns: '.implode(', ', self::COLUMNS));
        }
        $rows = [];
        while (($line = fgetcsv($stream, escape: '')) !== false) {
            if ($line === [null]) {
                continue;
            }
            if (count($line) !== count($header) || count($rows) >= 500) {
                throw new ParseFailed('Row '.(count($rows) + 2).' has the wrong number of cells, or the file has over 500 rows');
            }
            $row = array_map(fn (string $value): ?string => trim(strip_tags($value)) ?: null, array_combine($header, $line));
            if (! ctype_digit((string) $row['external_id']) || $row['title'] === null || $row['office'] === null) {
                throw new ParseFailed('Row '.(count($rows) + 2).' has no valid ID, title or office');
            }
            $rows[] = [
                'external_id' => $row['external_id'], 'title' => mb_substr($row['title'], 0, 1000), 'office' => mb_substr($row['office'], 0, 250), 'nature' => 'Works', 'status' => 'Live',
                'district_text' => $row['district_text'] ?? null, 'method' => $row['method'] ?? null, 'closes_at' => Html::requireTime((string) $row['closes_at'], 'closes_at'),
                'published_at' => isset($row['published_at']) ? Html::requireTime($row['published_at'], 'published_at') : null,
                'security_amount' => Money::parse($row['security_amount'] ?? null)?->__toString(), 'app_id' => $row['app_id'] ?? null, 'package_no' => $row['package_no'] ?? null,
                'duration_months' => isset($row['duration_months']) ? (int) $row['duration_months'] : null, 'lots' => [],
            ];
        }
        foreach ($rows as $row) {
            $this->save($row);
        }

        return count($rows);
    }

    public function reparse(ParseFailure $failure): void
    {
        $page = RawPage::query()->find($failure->raw_page_id);
        if ($page === null || $failure->kind !== 'notice') {
            throw new ParseFailed('Only stored notice pages can be read again');
        }
        $this->save(NoticeParser::parse((string) gzdecode((string) base64_decode($page->body, true)), $failure->ref));
        $failure->update(['resolved_at' => now()]);
    }

    /** @param array<string, mixed> $notice */
    private function save(array $notice): void
    {
        // Same source name as the collector, because it is the same tender ID on the same portal.
        $tender = $this->writer->saveNotice('egp', $notice, NoticeParser::VERSION);
        $this->estimates->resolve($tender, mayFetch: false);
    }
}

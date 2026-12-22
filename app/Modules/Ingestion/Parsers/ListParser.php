<?php

namespace App\Modules\Ingestion\Parsers;

use App\Modules\Ingestion\ParseFailed;

/** Rows from /TenderDetailsServlet. */
final class ListParser
{
    public const VERSION = 2;

    /** @return array{rows: list<array<string, mixed>>, total_pages: int} */
    public static function parse(string $html): array
    {
        $xpath = Html::xpath("<table>$html</table>");
        $rows = [];
        foreach ($xpath->query('//tr[.//input[@name="id"]]') as $row) {
            $cells = iterator_to_array($xpath->query('./td', $row));
            if (count($cells) !== 6) {
                throw new ParseFailed('A list row has '.count($cells).' cells, expected 6');
            }
            [$id, $reference, $status] = Html::pieces($cells[1]) + ['', '', ''];
            $hidden = $xpath->evaluate('string(.//input[@name="id"]/@value)', $row);
            if ($id === '' || $id !== $hidden) {
                throw new ParseFailed('The tender ID does not match its link');
            }
            $office = Html::pieces($cells[3]);
            [$type, $method] = Html::pieces($cells[4]) + ['', ''];
            [$published, $closes] = Html::pieces($cells[5]) + ['', ''];
            $rows[] = [
                'external_id' => $id,
                'reference' => mb_substr($reference, 0, 250),
                ...Html::status($status ?: 'Live'),
                'nature' => mb_substr(Html::pieces($cells[2])[0] ?? throw new ParseFailed('No nature in a list row'), 0, 60),
                'title' => Html::text($xpath->query('.//span[starts-with(@id, "tenderBrief_")]', $row)->item(0), 1000),
                'ministry' => $office[0] ?? null,
                'office' => $office === [] ? null : mb_substr($office[count($office) - 1], 0, 250),
                'procurement_type' => mb_substr($type, 0, 20),
                'method' => Html::method($method),
                'published_at' => Html::requireTime($published, 'publishing time'),
                'closes_at' => Html::requireTime($closes, 'closing time'),
            ];
        }
        $pages = (int) $xpath->evaluate('string(//input[@id="totalPages"]/@value)');
        if ($rows === [] && ! str_contains($html, 'noRecordFound')) {
            throw new ParseFailed('The list has no rows');
        }

        return ['rows' => $rows, 'total_pages' => $pages];
    }
}

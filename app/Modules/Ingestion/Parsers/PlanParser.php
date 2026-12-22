<?php

namespace App\Modules\Ingestion\Parsers;

use App\Modules\Ingestion\ParseFailed;

/** Packages of an annual procurement plan, from /SearchServlet. */
final class PlanParser
{
    public const VERSION = 1;

    /** @return array{packages: list<array<string, string>>, total_pages: int} */
    public static function parse(string $html, string $appId): array
    {
        if (str_contains($html, 'noRecordFound')) {
            return ['packages' => [], 'total_pages' => 0];
        }
        $xpath = Html::xpath("<table>$html</table>");
        $packages = [];
        foreach ($xpath->query('//tr[td]') as $row) {
            $cells = iterator_to_array($xpath->query('./td', $row));
            if (count($cells) !== 7 || Html::text($cells[1]) !== $appId) {
                throw new ParseFailed('Unexpected plan row');
            }
            $office = Html::pieces($cells[2]);
            [$cost, $method] = Html::pieces($cells[6]) + ['', ''];
            if (! preg_match('/^\d+(\.\d+)?$/', $cost)) {
                throw new ParseFailed('Unreadable plan cost');
            }
            $packages[] = [
                'package_no' => Html::pieces($cells[5])[0] ?? '',
                'office' => $office === [] ? '' : $office[count($office) - 1],
                'description' => Html::text($xpath->query('.//a', $cells[5])->item(0), 1000),
                'cost' => $cost,
                'method' => $method,
            ];
        }
        if ($packages === []) {
            throw new ParseFailed('The plan has no rows');
        }

        return ['packages' => $packages, 'total_pages' => (int) $xpath->evaluate('string(//input[@id="totalPages"]/@value)')];
    }
}

<?php

namespace App\Modules\Estimates;

/** Finds the plan package a tender was published from. */
final class PackageMatcher
{
    private const SIMILAR_ENOUGH = 85.0;

    public static function normalise(string $number): string
    {
        return mb_strtoupper(preg_replace(['/\s+/u', '/[-_\/–—]+/u'], ['', '-'], trim($number)) ?? '');
    }

    /**
     * @param  list<array{package_no: string, description: string, cost: string, method: string}>  $packages  from the same office
     * @return array{confidence: string, package: array<string, string>}|null
     */
    public static function find(string $packageNo, string $description, array $packages): ?array
    {
        $exact = array_values(array_filter($packages, fn (array $package): bool => self::normalise($package['package_no']) === self::normalise($packageNo)));
        if (count($exact) === 1) {
            return ['confidence' => 'exact', 'package' => $exact[0]];
        }
        $scored = [];
        foreach ($exact ?: $packages as $package) {
            similar_text(self::plain($description), self::plain($package['description']), $percent);
            if ($percent >= self::SIMILAR_ENOUGH) {
                $scored[] = [$percent, $package];
            }
        }
        usort($scored, fn (array $a, array $b): int => $b[0] <=> $a[0]);
        // Two equally good candidates mean we cannot tell.
        if ($scored === [] || (isset($scored[1]) && $scored[0][0] - $scored[1][0] < 1)) {
            return null;
        }

        return ['confidence' => 'probable', 'package' => $scored[0][1]];
    }

    private static function plain(string $text): string
    {
        return mb_substr(trim(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower($text)) ?? ''), 0, 500);
    }
}

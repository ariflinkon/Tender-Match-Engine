<?php

namespace App\Modules\Matching\Engine;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/** Is this our kind of work? A score from 0 to 100, kept apart from eligibility. */
final class Relevance
{
    public const WEIGHTS = ['work_type' => 40, 'past_work' => 20, 'district' => 15, 'value' => 15, 'method_time' => 10];

    /**
     * @param  array<string, int>  $weights
     * @param  list<string>  $categoryTypes  work types found only in the noisy category field
     * @return array{score: int, factors: array<string, array{points: int, max: int, reason: string}>}
     */
    public static function score(TenderFacts $tender, Capability $company, array $weights, CarbonImmutable $now, array $categoryTypes = []): array
    {
        $wanted = $company->workTypes;
        $done = array_values(array_unique(array_merge(...array_column($company->contracts, 'work_types') ?: [[]])));
        $factors = [];

        $hits = array_intersect($tender->workTypes, $wanted);
        $factors['work_type'] = match (true) {
            $hits !== [] => [1.0, 'matches_preference'],
            $wanted === [] && $tender->workTypes !== [] => [0.5, 'no_preference'],
            // The category field lists almost everything, so it can add 5 points at most.
            array_intersect($categoryTypes, $wanted) !== [] => [min(1, 5 / max(1, $weights['work_type'])), 'category_only'],
            default => [0.0, $tender->workTypes === [] ? 'unclassified' : 'other_work'],
        };
        $factors['past_work'] = match (true) {
            $done === [] => [0.0, 'no_contracts'],
            array_intersect($tender->workTypes, $done) !== [] => [1.0, 'done_before'],
            default => [0.0, 'not_done_before'],
        };
        $factors['district'] = match (true) {
            $company->districts === [] => [0.5, 'no_preference'],
            $tender->district !== null && in_array($tender->district, $company->districts, true) => [1.0, 'in_district'],
            default => [0.0, 'outside_district'],
        };
        $factors['value'] = self::valueFit($tender, $company->minValue, $company->maxValue);
        $days = $now->diffInDays($tender->closesAt);
        $factors['method_time'] = match (true) {
            $company->methods !== [] && ! in_array($tender->method, $company->methods, true) => [0.0, 'other_method'],
            $days < $company->minDays => [0.3, 'little_time'],
            default => [1.0, 'enough_time'],
        };

        $score = 0;
        $out = [];
        foreach ($factors as $name => [$ratio, $reason]) {
            $points = (int) round($weights[$name] * $ratio);
            $score += $points;
            $out[$name] = ['points' => $points, 'max' => $weights[$name], 'reason' => $reason];
        }

        return ['score' => min(100, $score), 'factors' => $out];
    }

    /** @return array{float, string} */
    private static function valueFit(TenderFacts $tender, ?BigDecimal $min, ?BigDecimal $max): array
    {
        return match (true) {
            $min === null && $max === null => [0.5, 'no_preference'],
            ! $tender->hasEstimate() => [0.5, 'value_unknown'],
            $min !== null && $tender->estimate->isLessThan($min) => [0.0, 'below_band'],
            $max !== null && $tender->estimate->isGreaterThan($max) => [0.0, 'above_band'],
            default => [1.0, 'in_band'],
        };
    }
}

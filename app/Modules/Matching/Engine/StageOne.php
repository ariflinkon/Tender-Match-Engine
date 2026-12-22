<?php

namespace App\Modules\Matching\Engine;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/** Eligibility before the tender document is read. Its answers are predictions and never say a company qualifies. */
final class StageOne
{
    /**
     * @param  array<string, array<string, mixed>>  $guidance
     * @return array{code: string, reason: string, document_type: ?string, checks: list<array<string, mixed>>}
     */
    public static function evaluate(TenderFacts $tender, Capability $company, array $guidance, CarbonImmutable $now): array
    {
        $type = $tender->documentType();
        $result = fn (string $code, string $reason, array $checks = []): array => [
            'code' => $code, 'reason' => $reason, 'document_type' => $type, 'checks' => $checks,
        ];

        if (! $tender->live || $tender->closesAt->lessThanOrEqualTo($now)) {
            return $result('BLOCKED', 'closed');
        }
        if ($tender->isLimited()) {
            if ($company->enlistments === []) {
                return $result('BLOCKED', 'no_enlistment');
            }
            if ($company->enlistments === null) {
                return $result('NEEDS_DOC', 'enlistment_unknown');
            }
        }
        $rules = $type === null ? null : ($guidance[$type] ?? null);
        $predictable = $rules !== null && $tender->estimate !== null && ! in_array($tender->estimateConfidence, ['unknown', 'unit_uncertain'], true);
        if (! $predictable && $tender->stated === []) {
            return $result('NEEDS_DOC', 'no_estimate');
        }

        // What the notice prints replaces our own prediction of the same requirement.
        $stated = self::stated($tender, $company);
        $checks = [...$stated, ...($predictable ? self::checks($tender, $company, array_diff_key($rules, $tender->stated)) : [])];
        $status = array_column($checks, 'status');

        return match (true) {
            in_array('below', array_column($stated, 'status'), true) => $result('GAP_LIKELY', 'below_notice', $checks),
            in_array('below', $status, true) => $result('GAP_LIKELY', 'below_range', $checks),
            ! $predictable => $result('NEEDS_DOC', in_array('missing', $status, true) ? 'profile_incomplete' : 'notice_met', $checks),
            $tender->isLimited() => $result('NEEDS_DOC', 'enlistment_check', $checks),
            array_unique($status) === ['above'] && $tender->hasEstimate() => $result('LIKELY', 'above_range', $checks),
            default => $result('NEEDS_DOC', in_array('missing', $status, true) ? 'profile_incomplete' : 'inside_range', $checks),
        };
    }

    /** @return list<array<string, mixed>> */
    private static function stated(TenderFacts $tender, Capability $company): array
    {
        $checks = [];
        foreach ($tender->stated as $key => $value) {
            $need = BigDecimal::of($value);
            $have = match ($key) {
                'experience_years' => $company->experienceYears === null ? null : BigDecimal::of($company->experienceYears),
                'capacity' => $company->capacity($tender->durationMonths ?? 12),
                'similar_contract' => $company->largestContract($tender->workTypes),
                'turnover' => $company->averageTurnover,
                'liquid_assets' => $company->liquidAssets,
            };
            $checks[] = [
                'key' => $key, 'clause' => null, 'min' => (string) $need, 'max' => (string) $need, 'have' => $have === null ? null : (string) $have,
                'short' => $have?->isLessThan($need) ? (string) $need->minus($have) : null,
                'status' => $have === null ? 'missing' : ($have->isLessThan($need) ? 'below' : 'above'), 'source' => 'notice', 'confidence' => 'stated',
            ];
        }

        return $checks;
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return list<array<string, mixed>>
     */
    private static function checks(TenderFacts $tender, Capability $company, array $rules): array
    {
        $estimate = $tender->estimate;
        $months = $tender->durationMonths;
        $checks = [];
        foreach (['similar_contract', 'turnover', 'liquid_assets', 'capacity'] as $key) {
            if (! isset($rules[$key])) {
                continue;
            }
            [$clause, $low, $high] = $rules[$key];
            // Without a duration, only the figures that do not depend on it can be predicted.
            if ($months === null && in_array($key, ['turnover', 'liquid_assets'], true)) {
                continue;
            }
            $need = fn (string $factor): BigDecimal => match ($key) {
                'turnover' => Formulas::turnover($estimate, $months, $factor),
                'liquid_assets' => Formulas::liquidAssets($estimate, $months, $factor),
                default => Formulas::share($estimate, $factor),
            };
            $have = match ($key) {
                'similar_contract' => $company->largestContract($tender->workTypes),
                'turnover' => $company->averageTurnover,
                'liquid_assets' => $company->liquidAssets,
                'capacity' => $company->capacity($months ?? 12),
            };
            [$min, $max] = [$need($low), $need($high)];
            $checks[] = [
                'key' => $key,
                'clause' => $clause,
                'min' => (string) $min,
                'max' => (string) $max,
                'have' => $have === null ? null : (string) $have,
                'short' => $have !== null && $have->isLessThan($min) ? (string) $min->minus($have) : null,
                'status' => match (true) {
                    $have === null => 'missing',
                    $have->isLessThan($min) => 'below',
                    // With only a lower bound for the estimate, the true range may be higher.
                    $have->isGreaterThanOrEqualTo($max) && $tender->hasEstimate() => 'above',
                    default => 'between',
                },
                'source' => $tender->hasEstimate() ? 'plan_estimate' : 'security_bound',
                'confidence' => $tender->estimateConfidence,
            ];
        }

        return $checks;
    }
}

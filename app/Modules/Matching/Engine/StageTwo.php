<?php

namespace App\Modules\Matching\Engine;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;

/** Eligibility against requirements the user confirmed from the tender document. */
final class StageTwo
{
    /** Money requirements a permitted joint venture can cover. */
    private const JV_FIXES = ['turnover', 'capacity', 'similar_contract', 'similar_count'];

    /**
     * @param  list<array{key: string, value: ?string, confirmed: bool, not_stated?: bool, clause?: ?string, source?: string}>  $requirements
     * @param  array<string, bool>  $answers  the user's own yes or no for table requirements such as personnel
     * @return array{code: string, checks: list<array<string, mixed>>}
     */
    public static function evaluate(TenderFacts $tender, Capability $company, array $requirements, array $answers, bool $jvAllowed, CarbonImmutable $now, int $fixDays = 5): array
    {
        $checks = [];
        foreach ($requirements as $requirement) {
            if ($requirement['not_stated'] ?? false) {
                // "Not stated" is itself an answer the user has to give.
                if ($requirement['confirmed']) {
                    continue;
                }
            }
            $checks[] = self::check($tender, $company, $requirement, $answers, $jvAllowed);
        }
        if ($tender->closesAt->lessThanOrEqualTo($now)) {
            return ['code' => 'FAILS', 'checks' => $checks];
        }

        $status = array_column($checks, 'status');
        $failed = array_filter($checks, fn (array $check): bool => $check['status'] === 'fail');
        $fixable = array_filter($failed, fn (array $check): bool => $check['fix'] !== null);
        $timeLeft = $now->diffInDays($tender->closesAt) >= $fixDays;

        return ['checks' => $checks, 'code' => match (true) {
            count($failed) > count($fixable) => 'FAILS',
            $checks === [] || in_array('unclear', $status, true) => 'REVIEW',
            $failed !== [] => $timeLeft ? 'FIXABLE' : 'FAILS',
            default => 'MEETS',
        }];
    }

    /**
     * @param  array<string, mixed>  $requirement
     * @param  array<string, bool>  $answers
     * @return array<string, mixed>
     */
    private static function check(TenderFacts $tender, Capability $company, array $requirement, array $answers, bool $jvAllowed): array
    {
        $key = $requirement['key'];
        $have = match ($key) {
            'experience_years' => $company->experienceYears === null ? null : BigDecimal::of($company->experienceYears),
            'similar_contract' => $company->largestContract($tender->workTypes),
            'similar_count' => BigDecimal::of(count(array_filter($company->contracts, fn (array $contract): bool => $contract['public'] && $contract['prime']))),
            'turnover' => $company->averageTurnover,
            'liquid_assets' => $company->liquidAssets,
            'capacity' => $company->capacity($tender->durationMonths ?? 12),
            default => null,
        };
        $yesNo = in_array($key, ['personnel', 'equipment', 'enlistment', 'documents'], true);

        try {
            $need = $yesNo || $requirement['value'] === null ? null : BigDecimal::of($requirement['value']);
        } catch (MathException) {
            $need = null;
        }
        if ($yesNo) {
            $status = isset($answers[$key]) ? ($answers[$key] ? 'pass' : 'fail') : 'unclear';
        } else {
            $status = $need === null || $have === null ? 'unclear' : ($have->isGreaterThanOrEqualTo($need) ? 'pass' : 'fail');
        }
        // A figure nobody confirmed can never pass or fail a company.
        if (! $requirement['confirmed']) {
            $status = 'unclear';
        }

        return [
            'key' => $key,
            'clause' => $requirement['clause'] ?? null,
            'need' => $yesNo ? $requirement['value'] : ($need === null ? null : (string) $need),
            'have' => $have === null ? null : (string) $have,
            'short' => $status === 'fail' && $need !== null && $have !== null ? (string) $need->minus($have) : null,
            'status' => $status,
            'confirmed' => $requirement['confirmed'],
            'source' => $requirement['source'] ?? 'tender_document',
            'fix' => $status !== 'fail' ? null : match (true) {
                $key === 'liquid_assets' => 'credit_line',
                $key === 'personnel' => 'hire',
                $key === 'equipment' => 'lease',
                $key === 'enlistment' => 'enlist',
                $key === 'documents' => 'renew',
                $jvAllowed && in_array($key, self::JV_FIXES, true) => 'joint_venture',
                default => null,
            },
        ];
    }
}

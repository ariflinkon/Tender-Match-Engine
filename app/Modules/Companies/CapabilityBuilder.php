<?php

namespace App\Modules\Companies;

use App\Modules\Companies\Models\Commitment;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Enlistment;
use App\Modules\Companies\Models\LiquidityItem;
use App\Modules\Companies\Models\PastContract;
use App\Modules\Companies\Models\Turnover;
use App\Modules\Matching\Engine\Capability;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Turns a stored profile into the figures the engine reads. */
final class CapabilityBuilder
{
    public function __construct(private CurrentCompany $current) {}

    public function build(Company $company): Capability
    {
        return $this->current->run($company, function () use ($company): Capability {
            $profile = $company->profile;
            $decimal = fn (?string $value): ?BigDecimal => $value === null || $value === '' ? null : BigDecimal::of($value);
            $sum = fn (array $values): BigDecimal => array_reduce($values, fn (BigDecimal $total, string $value) => $total->plus($value), BigDecimal::zero());

            $turnovers = Turnover::query()->orderByDesc('financial_year')->limit(5)->pluck('public_amount')->all();
            $liquid = LiquidityItem::query()->where(fn ($query) => $query->whereNull('expires_on')->orWhere('expires_on', '>=', today('Asia/Dhaka')->toDateString()))->pluck('amount')->all();
            $commitments = Commitment::query()->get();
            $enlistments = Enlistment::query()->get();

            return new Capability(
                experienceYears: $profile?->founded_on === null ? null : (int) $profile->founded_on->diffInYears(now()),
                contracts: PastContract::query()->get()->map(fn (PastContract $contract): array => [
                    // Only the company's own part of a joint contract counts.
                    'value' => $contract->role === 'jv' && $contract->jv_share !== null
                        ? BigDecimal::of($contract->value)->multipliedBy((string) $contract->jv_share)->dividedBy(100, 2, RoundingMode::HalfUp)
                        : BigDecimal::of($contract->value),
                    'work_types' => $contract->work_types ?? [], 'public' => $contract->is_public, 'prime' => $contract->role !== 'sub',
                    'completed' => $contract->completed_on->toDateString(), 'title' => $contract->title,
                ])->all(),
                averageTurnover: $turnovers === [] ? null : $sum($turnovers)->dividedBy(count($turnovers), 2, RoundingMode::HalfUp),
                liquidAssets: $liquid === [] ? null : $sum($liquid),
                bestYear: $decimal($profile?->best_year_value),
                commitments: $commitments->isEmpty() && $profile?->has_ongoing_work !== false ? null : $commitments->map(fn (Commitment $item): array => [
                    'remaining' => BigDecimal::max(0, BigDecimal::of($item->contract_value)->minus($item->billed)),
                    'months_left' => max(1, (int) ceil(now()->diffInMonths($item->expected_completion))),
                ])->all(),
                enlistments: $enlistments->isEmpty() && $profile?->has_enlistment !== false ? null
                    : $enlistments->map(fn (Enlistment $item): array => ['pe' => $item->organisation, 'valid_until' => $item->valid_until?->toDateString()])->all(),
                districts: $profile?->districts ?? [],
                workTypes: $profile?->work_types ?? [],
                minValue: $decimal($profile?->min_value),
                maxValue: $decimal($profile?->max_value),
                methods: $profile?->methods ?? [],
                minDays: $profile?->min_days ?? 3,
            );
        });
    }
}

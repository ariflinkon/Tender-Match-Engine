<?php

namespace App\Modules\Matching\Engine;

use Brick\Math\BigDecimal;

/** What one company, or a joint venture, can show. Null means the company has not told us. */
final readonly class Capability
{
    /**
     * @param  list<array{value: BigDecimal, work_types: list<string>, public: bool, prime: bool, completed: string, title: string}>  $contracts
     * @param  list<array{remaining: BigDecimal, months_left: int}>|null  $commitments
     * @param  list<array{pe: string, valid_until: ?string}>|null  $enlistments
     * @param  list<string>  $districts
     * @param  list<string>  $workTypes
     * @param  list<string>  $methods
     */
    public function __construct(
        public ?int $experienceYears = null,
        public array $contracts = [],
        public ?BigDecimal $averageTurnover = null,
        public ?BigDecimal $liquidAssets = null,
        public ?BigDecimal $bestYear = null,
        public ?array $commitments = null,
        public ?array $enlistments = null,
        public array $districts = [],
        public array $workTypes = [],
        public ?BigDecimal $minValue = null,
        public ?BigDecimal $maxValue = null,
        public array $methods = [],
        public int $minDays = 3,
    ) {}

    public function capacity(int $durationMonths): ?BigDecimal
    {
        if ($this->bestYear === null) {
            return null;
        }
        $busy = BigDecimal::zero();
        foreach ($this->commitments ?? [] as $item) {
            $busy = $busy->plus(Formulas::commitmentWithin($item['remaining'], $item['months_left'], $durationMonths));
        }

        return Formulas::tenderCapacity($this->bestYear, $durationMonths, $busy);
    }

    /** Largest completed public contract as prime contractor, preferring the tender's own kind of work. */
    public function largestContract(array $workTypes = []): ?BigDecimal
    {
        $best = null;
        foreach ($this->contracts as $contract) {
            if (! $contract['public'] || ! $contract['prime']) {
                continue;
            }
            if ($workTypes !== [] && $contract['work_types'] !== [] && array_intersect($workTypes, $contract['work_types']) === []) {
                continue;
            }
            $best = $best === null || $contract['value']->isGreaterThan($best) ? $contract['value'] : $best;
        }

        return $best;
    }
}

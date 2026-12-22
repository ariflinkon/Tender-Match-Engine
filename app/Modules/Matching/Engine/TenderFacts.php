<?php

namespace App\Modules\Matching\Engine;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/** The tender figures the engine needs. */
final readonly class TenderFacts
{
    /**
     * @param  list<string>  $workTypes
     * @param  array<string, string>  $stated  requirements printed in the notice, by key
     */
    public function __construct(
        public string $title,
        public ?string $method,
        public CarbonImmutable $closesAt,
        public string $procuringEntity = '',
        public ?string $district = null,
        public array $workTypes = [],
        public ?BigDecimal $estimate = null,
        public string $estimateConfidence = 'unknown',
        public ?int $durationMonths = null,
        public bool $live = true,
        public array $stated = [],
    ) {}

    public function hasEstimate(): bool
    {
        return $this->estimate !== null && in_array($this->estimateConfidence, ['exact', 'probable'], true);
    }

    public function isLimited(): bool
    {
        return $this->method === 'LTM';
    }

    /** Which standard tender document applies, or null when it cannot be told yet. */
    public function documentType(): ?string
    {
        return match (true) {
            $this->method === 'LTM' => 'e-PW2B',
            $this->method === 'OSTETM' => 'e-PW3A',
            $this->method === 'OTM' && $this->hasEstimate() => $this->estimate->isGreaterThan(50_000_000) ? 'e-PW3' : 'e-PW2A',
            // A lower bound above the limit settles it. One below the limit does not.
            $this->method === 'OTM' && $this->estimateConfidence === 'security_bound' && $this->estimate?->isGreaterThan(50_000_000) => 'e-PW3',
            default => null,
        };
    }
}

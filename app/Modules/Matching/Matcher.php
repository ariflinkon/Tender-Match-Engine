<?php

namespace App\Modules\Matching;

use App\Modules\Companies\CapabilityBuilder;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Companies\Models\Company;
use App\Modules\Matching\Engine\Capability;
use App\Modules\Matching\Engine\Relevance;
use App\Modules\Matching\Engine\StageOne;
use App\Modules\Matching\Engine\TenderFacts;
use App\Modules\Matching\Models\MatchResult;
use App\Modules\Matching\Models\RequirementCheck;
use App\Modules\Pipeline\Models\TrackedTender;
use App\Modules\Tenders\Models\Tender;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** Runs the engine on stored data and keeps the latest result per company and tender. */
final class Matcher
{
    public function __construct(private CapabilityBuilder $capabilities, private CurrentCompany $current, private RuleBook $rules) {}

    public static function facts(Tender $tender): TenderFacts
    {
        $estimate = $tender->estimate;

        return new TenderFacts(
            title: $tender->title,
            method: $tender->method,
            closesAt: $tender->closes_at,
            procuringEntity: (string) $tender->office,
            district: $tender->district_code,
            workTypes: $tender->workTypes->where('from_category', false)->pluck('work_type_code')->values()->all(),
            estimate: $estimate?->amount === null ? null : BigDecimal::of($estimate->amount),
            estimateConfidence: $estimate->confidence ?? 'unknown',
            durationMonths: $tender->duration_months,
            live: $tender->status === 'Live',
        );
    }

    /**
     * Matches every open Works tender. Results that would not change are skipped, so repeating a run is cheap.
     *
     * @return list<int> tenders that are newly a strong match
     */
    public function matchCompany(Company $company): array
    {
        return $this->current->run($company, function () use ($company): array {
            $capability = $this->capabilities->build($company);
            $base = $this->baseHash($capability);
            $known = MatchResult::query()->pluck('input_hash', 'tender_id');
            $tracked = TrackedTender::query()->pluck('tender_id')->flip();
            $strong = [];
            Tender::query()->open()->where('nature', 'Works')->with(['estimate', 'workTypes'])->chunkById(300, function ($tenders) use ($capability, $base, $known, $tracked, &$strong): void {
                DB::transaction(function () use ($tenders, $capability, $base, $known, $tracked, &$strong): void {
                    foreach ($tenders as $tender) {
                        $hash = $this->hash($base, $tender, $capability);
                        if ($known->get($tender->id) === $hash) {
                            continue;
                        }
                        $result = $this->evaluate($tender, $capability);
                        if ($result['relevance']['score'] < config('tender.min_score') && ! $tracked->has($tender->id)) {
                            if ($known->has($tender->id)) {
                                MatchResult::query()->where('tender_id', $tender->id)->whereNull('reported_at')->delete();
                            }

                            continue;
                        }
                        $this->store($tender, $result, $hash);
                        if (! $known->has($tender->id) && $result['relevance']['score'] >= config('tender.strong_score') && $result['verdict']['code'] !== 'BLOCKED') {
                            $strong[] = $tender->id;
                        }
                    }
                });
            });

            return $strong;
        });
    }

    /** One tender, up to date, whatever its score. */
    public function matchTender(Company $company, Tender $tender): MatchResult
    {
        return $this->current->run($company, function () use ($company, $tender): MatchResult {
            $capability = $this->capabilities->build($company);
            $tender->loadMissing(['estimate', 'workTypes']);
            $hash = $this->hash($this->baseHash($capability), $tender, $capability);
            $existing = MatchResult::query()->with('checks')->where('tender_id', $tender->id)->first();

            return $existing?->input_hash === $hash ? $existing : DB::transaction(fn (): MatchResult => $this->store($tender, $this->evaluate($tender, $capability), $hash));
        });
    }

    /** @return array{relevance: array<string, mixed>, verdict: array<string, mixed>} */
    private function evaluate(Tender $tender, Capability $capability): array
    {
        $facts = self::facts($tender);
        $category = $tender->workTypes->where('from_category', true)->pluck('work_type_code')->values()->all();

        return [
            'relevance' => Relevance::score($facts, $capability, $this->rules->active()->weights, now(), $category),
            'verdict' => StageOne::evaluate($facts, $capability, $this->rules->guidance(), now()),
        ];
    }

    private function store(Tender $tender, array $result, string $hash): MatchResult
    {
        $match = MatchResult::query()->updateOrCreate(['tender_id' => $tender->id], [
            'score' => $result['relevance']['score'], 'factors' => $result['relevance']['factors'], 'verdict' => $result['verdict']['code'], 'reason' => $result['verdict']['reason'],
            'document_type' => $result['verdict']['document_type'], 'rule_version' => $this->rules->active()->id, 'input_hash' => $hash,
        ]);
        RequirementCheck::query()->where('match_result_id', $match->id)->delete();
        foreach ($result['verdict']['checks'] as $check) {
            RequirementCheck::query()->create(['match_result_id' => $match->id, ...$check]);
        }

        return $match->load('checks');
    }

    private function baseHash(Capability $capability): string
    {
        return md5(json_encode($this->plain((array) $capability), JSON_THROW_ON_ERROR).$this->rules->fingerprint());
    }

    private function hash(string $base, Tender $tender, Capability $capability): string
    {
        return hash('sha256', implode('|', [
            $base, $tender->content_hash, $tender->status, $tender->closes_at->timestamp, $tender->estimate?->amount, $tender->estimate?->confidence,
            $tender->workTypes->pluck('from_category', 'work_type_code')->sortKeys()->toJson(),
            // Time passing changes a result only at these two points.
            (int) $tender->closes_at->isPast(), (int) (now()->diffInDays($tender->closes_at) < $capability->minDays),
        ]));
    }

    private function plain(array $values): array
    {
        return array_map(fn (mixed $value): mixed => match (true) {
            $value instanceof BigDecimal => (string) $value,
            is_array($value) => $this->plain($value),
            default => $value,
        }, $values);
    }
}

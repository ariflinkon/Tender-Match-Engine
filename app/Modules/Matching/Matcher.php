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
            stated: array_column($tender->notice_figures ?? [], 'value', 'key'),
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
                    $changed = [];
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
                        $changed[] = [$tender->id, $result, $hash];
                        if (! $known->has($tender->id) && $result['relevance']['score'] >= config('tender.strong_score') && $result['verdict']['code'] !== 'BLOCKED') {
                            $strong[] = $tender->id;
                        }
                    }
                    $this->store($changed);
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

            if ($existing?->input_hash === $hash) {
                return $existing;
            }
            DB::transaction(fn () => $this->store([[$tender->id, $this->evaluate($tender, $capability), $hash]]));

            return MatchResult::query()->with('checks')->where('tender_id', $tender->id)->firstOrFail();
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

    /**
     * Saves many results with a few queries, because a new company meets every open tender at once.
     *
     * @param  list<array{int, array<string, mixed>, string}>  $results  tender ID, result and input hash
     */
    private function store(array $results): void
    {
        if ($results === []) {
            return;
        }
        $company = $this->current->idOrFail();
        $rule = $this->rules->active()->id;
        MatchResult::query()->upsert(array_map(fn (array $row): array => [
            'company_id' => $company, 'tender_id' => $row[0], 'score' => $row[1]['relevance']['score'], 'factors' => json_encode($row[1]['relevance']['factors'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'verdict' => $row[1]['verdict']['code'], 'reason' => $row[1]['verdict']['reason'], 'document_type' => $row[1]['verdict']['document_type'], 'rule_version' => $rule, 'input_hash' => $row[2],
        ], $results), ['company_id', 'tender_id'], ['score', 'factors', 'verdict', 'reason', 'document_type', 'rule_version', 'input_hash', 'updated_at']);

        $ids = MatchResult::query()->whereIn('tender_id', array_column($results, 0))->pluck('id', 'tender_id');
        RequirementCheck::query()->whereIn('match_result_id', $ids)->delete();
        $empty = ['key' => null, 'clause' => null, 'min' => null, 'max' => null, 'have' => null, 'short' => null, 'status' => null, 'source' => null, 'confidence' => null];
        $checks = [];
        foreach ($results as [$tenderId, $result]) {
            foreach ($result['verdict']['checks'] as $check) {
                // Through the model, so what the company has is encrypted before it is saved.
                $checks[] = (new RequirementCheck)->forceFill(['match_result_id' => $ids[$tenderId], ...$empty, ...$check])->getAttributes();
            }
        }
        foreach (array_chunk($checks, 500) as $part) {
            RequirementCheck::query()->insert($part);
        }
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

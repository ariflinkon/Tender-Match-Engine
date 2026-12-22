<?php

namespace App\Modules\Documents;

use App\Modules\Companies\Models\CompanyDocument;
use App\Modules\Tenders\Models\Tender;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** The papers a Works tender usually asks for, checked against the company's own, and the steps to hand it in. The tender document decides. */
final class SubmissionGuide
{
    /** Paper to the kinds in the document list that cover it. An empty list means it is made for each tender. */
    private const PAPERS = [
        'trade_licence' => ['trade_licence'], 'tax_certificate' => ['tax_certificate'], 'vat_certificate' => ['vat_certificate'], 'enlistment' => ['enlistment'], 'electrical_licence' => ['electrical_licence'],
        'completion_certificate' => ['completion_certificate'], 'turnover_proof' => ['audit_report'], 'bank_paper' => ['credit_line', 'bank_solvency'], 'people_equipment' => [], 'declarations' => [], 'security' => [],
    ];

    /** @return array{papers: list<array<string, mixed>>, steps: list<array<string, mixed>>} */
    public function for(Tender $tender): array
    {
        $limited = $tender->method === 'LTM';
        $small = in_array($tender->method, ['RFQ', 'RFQU', 'RFQL'], true);
        $skip = array_keys(array_filter([
            'enlistment' => ! $limited, 'electrical_licence' => ! $tender->workTypes->contains('work_type_code', 'electrical'),
            'completion_certificate' => $limited || $small, 'turnover_proof' => $limited || $small, 'people_equipment' => $limited || $small, 'bank_paper' => $small, 'security' => $small && $tender->security_amount === null,
        ]));
        $owned = CompanyDocument::query()->get();
        $closes = $tender->closes_at->setTimezone('Asia/Dhaka')->toDateString();

        return [
            'papers' => collect(self::PAPERS)->except($skip)->map(fn (array $types, string $key): array => ['key' => $key, 'title' => __("guide.paper.$key"), 'note' => __("guide.paper_note.$key"), ...$this->state($owned->whereIn('type', $types), $types, $closes)])->values()->all(),
            'steps' => array_map(fn (array $step): array => ['key' => $step[0], 'title' => __("guide.step.$step[0]"), 'note' => __("guide.step_note.$step[0]"), 'at' => $step[1]?->toIso8601String()], $this->steps($tender)),
        ];
    }

    /**
     * What is still to do for one tender, as tasks with a date.
     *
     * @return list<array{label: string, due_on: ?string}>
     */
    public function tasks(Tender $tender): array
    {
        $guide = $this->for($tender);
        $papers = array_filter($guide['papers'], fn (array $paper): bool => $paper['state'] !== 'ready');
        $steps = array_filter($guide['steps'], fn (array $step): bool => $step['key'] !== 'opening' && ($step['at'] === null || now()->lt($step['at'])));

        return [
            ...array_map(fn (array $paper): array => ['label' => $paper['title'], 'due_on' => null], array_values($papers)),
            ...array_map(fn (array $step): array => ['label' => $step['title'], 'due_on' => $step['at'] === null ? null : now()->parse($step['at'])->setTimezone('Asia/Dhaka')->toDateString()], array_values($steps)),
        ];
    }

    /**
     * @param  Collection<int, CompanyDocument>  $owned
     * @param  list<string>  $types
     * @return array{state: string, expires_on: ?string}
     */
    private function state(Collection $owned, array $types, string $closes): array
    {
        $best = $owned->sortByDesc(fn (CompanyDocument $document): string => $document->expires_on?->toDateString() ?? '9999')->first();

        return ['expires_on' => $best?->expires_on?->toDateString(), 'state' => match (true) {
            $types === [] => 'make',
            $best === null => 'missing',
            $best->expires_on !== null && $best->expires_on->toDateString() < $closes => 'expires',
            default => 'ready',
        }];
    }

    /** @return list<array{string, ?CarbonInterface}> */
    private function steps(Tender $tender): array
    {
        return array_values(array_filter([
            ['register', null],
            ['buy', $tender->document_last_sale_at],
            ['read', null],
            $tender->meeting_at === null ? null : ['meeting', $tender->meeting_at],
            $tender->security_amount === null && $tender->security_last_at === null ? null : ['security', $tender->security_last_at],
            ['fill', null],
            ['submit', $tender->closes_at],
            ['opening', $tender->opens_at],
        ]));
    }
}

<?php

namespace App\Modules\Documents;

use App\Modules\Companies\CapabilityBuilder;
use App\Modules\Companies\Models\Company;
use App\Modules\Documents\Models\DocumentAnalysis;
use App\Modules\Documents\Models\StdTemplate;
use App\Modules\Documents\Models\TenderRequirement;
use App\Modules\Matching\Engine\JointVenture;
use App\Modules\Matching\Engine\StageTwo;
use App\Modules\Matching\Matcher;
use App\Modules\Matching\RuleBook;
use App\Modules\Tenders\Models\Tender;

/** Turns text the customer's browser read, or their own typing, into confirmed requirements and a result. */
final class Analyses
{
    public function __construct(private CapabilityBuilder $capabilities, private RuleBook $rules) {}

    /**
     * @param  list<array{page: int, text: string}>  $pages
     * @param  string  $method  text, ocr or manual
     */
    public function draft(Company $company, Tender $tender, int $userId, array $pages, string $method, ?string $chosenType): DocumentAnalysis
    {
        $templates = StdTemplate::query()->with('versions')->get()->keyBy('code');
        $text = implode("\n", array_column($pages, 'text'));
        $type = $chosenType ?? TdsParser::detect($text, $templates->keys()->all()) ?? Matcher::facts($tender)->documentType() ?? 'e-PW3';
        $template = $templates[$type];
        $definition = $template->versions->firstWhere('version', $template->active_version)->definition;

        $analysis = DocumentAnalysis::query()->create([
            'tender_id' => $tender->id, 'user_id' => $userId, 'document_type' => $type, 'template_version' => $template->active_version, 'method' => $method,
            'answers' => ['jv' => $definition['guidance']['jv']],
        ]);
        foreach (TdsParser::parse($pages, $definition['fields']) as $field) {
            unset($field['type']);
            $analysis->requirements()->create($field);
        }

        return $analysis;
    }

    /**
     * @param  array<int, array{value: ?string, confirmed: bool, not_stated: bool}>  $values  by requirement ID
     * @param  array<string, mixed>  $answers
     */
    public function confirm(DocumentAnalysis $analysis, array $values, array $answers): void
    {
        foreach ($analysis->requirements as $requirement) {
            if (isset($values[$requirement->id])) {
                $requirement->update($values[$requirement->id]);
            }
        }
        $analysis->update(['answers' => [...$analysis->answers, ...$answers], 'jv_allowed' => $answers['jv']['allowed'] ?? null, 'confirmed_at' => now()]);
        $this->evaluate($analysis->refresh());
    }

    /** Runs again when the profile or the tender changes. */
    public function evaluate(DocumentAnalysis $analysis): void
    {
        $facts = Matcher::facts($analysis->tender->loadMissing(['estimate', 'workTypes']));
        $answers = $analysis->answers;
        $jvAllowed = JointVenture::refusal($answers['jv'] ?? ['allowed' => false], $facts->hasEstimate() ? $facts->estimate : null) === null;
        $result = StageTwo::evaluate(
            $facts,
            $this->capabilities->build($analysis->company),
            $analysis->requirements->map(fn (TenderRequirement $row): array => $row->only(['key', 'value', 'confirmed', 'not_stated', 'clause']))->all(),
            $answers['table'] ?? [],
            $jvAllowed,
            now(),
            config('tender.fix_days'),
        );
        $analysis->update(['status' => 'done', 'verdict' => $result['code'], 'result' => ['checks' => $result['checks'], 'jv_allowed' => $jvAllowed, 'evaluated_at' => now()->toIso8601String(), 'rules' => $this->rules->active()->id]]);
    }
}

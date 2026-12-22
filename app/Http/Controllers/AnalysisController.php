<?php

namespace App\Http\Controllers;

use App\Modules\Billing\Access;
use App\Modules\Companies\CapabilityBuilder;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Companies\Models\JvPartner;
use App\Modules\Documents\Analyses;
use App\Modules\Documents\Models\DocumentAnalysis;
use App\Modules\Documents\Models\StdTemplate;
use App\Modules\Matching\Engine\Capability;
use App\Modules\Matching\Engine\Formulas;
use App\Modules\Matching\Engine\JointVenture;
use App\Modules\Matching\Matcher;
use App\Modules\Tenders\Models\Tender;
use App\Modules\Tenders\TenderPresenter;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AnalysisController extends Controller
{
    private const MONEY = ['similar_contract', 'turnover', 'liquid_assets', 'capacity'];

    public function __construct(private CurrentCompany $current, private Access $access, private Analyses $analyses) {}

    public function create(Tender $tender): Response
    {
        $company = $this->current->get();

        return Inertia::render('analyses/create', [
            'tender' => TenderPresenter::row($tender->load(['estimate', 'workTypes'])),
            'types' => StdTemplate::query()->pluck('code'), 'suggested' => Matcher::facts($tender)->documentType(),
            'used' => $this->access->used($company, 'analyses'), 'limit' => $this->access->limit($company, 'analyses'),
        ]);
    }

    public function store(Tender $tender, Request $request): RedirectResponse
    {
        $data = $request->validate([
            'method' => 'required|in:text,ocr,manual', 'document_type' => 'nullable|exists:std_templates,code',
            // Only the text of the data sheet pages comes here. The PDF stays in the browser.
            'pages' => 'array|max:60', 'pages.*.page' => 'required|integer|between:1,2000', 'pages.*.text' => 'nullable|string|max:20000',
        ]);
        if (! $this->access->consume($this->current->get(), 'analyses')) {
            throw ValidationException::withMessages(['pages' => __('app.analysis_limit')]);
        }
        $pages = array_map(fn (array $page): array => ['page' => (int) $page['page'], 'text' => strip_tags((string) ($page['text'] ?? ''))], $data['pages'] ?? []);

        return redirect()->route('analyses.show', $this->analyses->draft($this->current->get(), $tender, $request->user()->id, $pages, $data['method'], $data['document_type'] ?? null));
    }

    public function show(DocumentAnalysis $analysis): Response
    {
        $company = $this->current->get();
        $analysis->load(['requirements', 'tender.estimate', 'tender.workTypes']);
        $facts = Matcher::facts($analysis->tender);

        return Inertia::render('analyses/show', [
            'analysis' => [...$analysis->only(['id', 'document_type', 'method', 'status', 'verdict', 'answers', 'result']), 'at' => $analysis->created_at->toIso8601String(), 'requirements' => $analysis->requirements],
            'tender' => TenderPresenter::row($analysis->tender),
            'jv' => [
                'enabled' => $this->access->allows($company, 'jv_simulator'),
                'refusal' => JointVenture::refusal($analysis->answers['jv'] ?? ['allowed' => false], $facts->hasEstimate() ? $facts->estimate : null),
                'partners' => JvPartner::query()->get(['id', 'name']),
            ],
            'canExport' => $this->access->allows($company, 'export'),
        ]);
    }

    public function update(DocumentAnalysis $analysis, Request $request): RedirectResponse
    {
        $data = $request->validate([
            'values' => 'required|array|max:20', 'values.*.value' => 'nullable|string|max:600', 'values.*.confirmed' => 'required|boolean', 'values.*.not_stated' => 'required|boolean',
            'table' => 'array', 'table.*' => 'nullable|boolean', 'jv.allowed' => 'required|boolean', 'jv.lead' => 'required|numeric|between:0,100', 'jv.other' => 'required|numeric|between:0,100',
        ]);
        $values = [];
        foreach ($analysis->requirements as $row) {
            $input = $data['values'][$row->id] ?? null;
            if ($input === null) {
                continue;
            }
            $values[$row->id] = [...$input, 'value' => $input['not_stated'] ? null : $this->readValue($row->key, $input['value'] ?? null, "values.{$row->id}.value")];
            // Something confirmed must have a value, or say that the document has none.
            if ($input['confirmed'] && ! $input['not_stated'] && $values[$row->id]['value'] === null) {
                throw ValidationException::withMessages(["values.{$row->id}.value" => __('app.value_or_not_stated')]);
            }
        }
        $this->analyses->confirm($analysis, $values, [
            'table' => array_filter(array_intersect_key($data['table'] ?? [], array_flip(['personnel', 'equipment', 'enlistment', 'documents'])), fn ($answer): bool => $answer !== null),
            'jv' => [...($analysis->answers['jv'] ?? []), 'allowed' => $data['jv']['allowed'], 'lead' => (string) $data['jv']['lead'], 'other' => (string) $data['jv']['other'],
                // The document itself now says whether a joint venture is allowed.
                'min_estimate' => null],
        ]);

        return back()->with('success', __('app.analysed'));
    }

    /** Runs the joint venture check with the same engine as the verdicts. */
    public function simulate(DocumentAnalysis $analysis, Request $request, CapabilityBuilder $capabilities): JsonResponse
    {
        $company = $this->current->get();
        abort_unless($this->access->allows($company, 'jv_simulator'), 403);
        $data = $request->validate(['partners' => 'required|array|between:1,4', 'partners.*' => 'integer|distinct', 'shares' => 'required|array|between:2,5', 'shares.*' => 'required|numeric|between:0,100']);
        $facts = Matcher::facts($analysis->load(['requirements', 'tender.estimate', 'tender.workTypes'])->tender);
        $jv = $analysis->answers['jv'] ?? ['allowed' => false];
        $refusal = JointVenture::refusal($jv, $facts->hasEstimate() ? $facts->estimate : null);
        if ($refusal !== null) {
            return response()->json(['refusal' => $refusal]);
        }
        $partners = JvPartner::query()->findOrFail($data['partners']);
        $members = [$this->self($capabilities->build($company), $company->name, $facts->durationMonths ?? 12)];
        foreach ($data['partners'] as $id) {
            $members[] = $this->partner($partners->find($id), $facts->durationMonths ?? 12);
        }
        $checks = [];
        foreach ($analysis->requirements->whereIn('key', ['turnover', 'liquid_assets', 'capacity'])->whereNotNull('value') as $row) {
            $values = array_map(fn (array $member): ?BigDecimal => $member[$row->key] === null ? null : BigDecimal::of($member[$row->key]), $members);
            // The e-PW2A share table does not mention turnover, so there only the total counts.
            $noShare = $row->key === 'turnover' && $analysis->document_type === 'e-PW2A';
            $checks[] = ['key' => $row->key, 'required' => $row->value, 'confirmed' => $row->confirmed, ...JointVenture::check(BigDecimal::of($row->value), $values, $noShare ? '0' : $jv['lead'], $noShare ? '0' : $jv['other'])];
        }

        return response()->json(['refusal' => null, 'members' => array_column($members, 'name'), 'checks' => $checks,
            'problems' => JointVenture::shareProblems(array_map(strval(...), $data['shares']), $jv['lead'], $jv['other'])]);
    }

    /** @return array<string, ?string> */
    private function self(Capability $capability, string $name, int $months): array
    {
        return ['name' => $name, 'turnover' => $capability->averageTurnover?->__toString(), 'liquid_assets' => $capability->liquidAssets?->__toString(), 'capacity' => $capability->capacity($months)?->__toString()];
    }

    /** @return array<string, ?string> */
    private function partner(JvPartner $partner, int $months): array
    {
        return ['id' => $partner->id, 'name' => $partner->name, 'turnover' => $partner->average_turnover, 'liquid_assets' => $partner->liquid_assets,
            'capacity' => $partner->best_year_value === null ? null : (string) Formulas::tenderCapacity(BigDecimal::of($partner->best_year_value), $months, BigDecimal::of($partner->commitments_value ?? 0))];
    }

    public function report(DocumentAnalysis $analysis): Response
    {
        abort_unless($this->access->allows($this->current->get(), 'export'), 403);

        return Inertia::render('analyses/report', [
            'company' => $this->current->get()->name,
            'tender' => TenderPresenter::detail($analysis->tender->load(['estimate', 'workTypes', 'lots', 'versions'])),
            'analysis' => [...$analysis->only(['id', 'document_type', 'verdict', 'result']), 'at' => $analysis->updated_at->toIso8601String()],
        ]);
    }

    private function readValue(string $key, ?string $value, string $field): ?string
    {
        $value = $value === null ? null : trim(strip_tags($value));
        if ($value === null || $value === '') {
            return null;
        }
        if (in_array($key, self::MONEY, true)) {
            return Money::parse($value)?->__toString() ?? throw ValidationException::withMessages([$field => __('app.money_unreadable')]);
        }
        if (in_array($key, ['experience_years', 'similar_count'], true)) {
            $number = Money::toEnglishDigits($value);

            return ctype_digit($number) ? $number : throw ValidationException::withMessages([$field => __('app.number_needed')]);
        }

        return $value;
    }
}

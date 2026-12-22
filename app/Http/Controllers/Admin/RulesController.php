<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Models\StdTemplate;
use App\Modules\Documents\TdsParser;
use App\Modules\Matching\Engine\Relevance;
use App\Modules\Matching\Engine\WorkTypeClassifier;
use App\Modules\Matching\Models\RuleVersion;
use App\Modules\Matching\RuleBook;
use App\Modules\Tenders\Models\District;
use App\Modules\Tenders\Models\DistrictAlias;
use App\Modules\Tenders\Models\Tender;
use App\Modules\Tenders\Models\WorkType;
use App\Modules\Tenders\Models\WorkTypePhrase;
use App\Modules\Tenders\ReclassifyTenders;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Weights, phrases, district spellings and document templates. Every change is a new version that can be rolled back. */
class RulesController extends Controller
{
    public function __construct(private RuleBook $rules) {}

    public function index(): Response
    {
        return Inertia::render('admin/rules', [
            'active' => $this->rules->active()->only(['id', 'weights', 'note']),
            'versions' => RuleVersion::query()->latest('id')->limit(20)->get(['id', 'note', 'active', 'created_at', 'weights']),
            'types' => WorkType::query()->with('phrases')->get(),
            'aliases' => DistrictAlias::query()->orderBy('district_code')->get(), 'districts' => District::query()->orderBy('name_en')->get(),
            'unknown' => Tender::query()->whereNull('district_code')->whereNotNull('district_text')->distinct()->limit(50)->pluck('district_text'),
            'templates' => StdTemplate::query()->with('versions')->get()->map(fn (StdTemplate $template): array => ['id' => $template->id, 'code' => $template->code, 'active_version' => $template->active_version,
                'versions' => $template->versions->sortByDesc('version')->values()->map(fn ($version): array => ['version' => $version->version, 'definition' => $version->definition, 'at' => $version->created_at->toIso8601String()])]),
        ]);
    }

    public function weights(Request $request): RedirectResponse
    {
        $data = $request->validate(['note' => 'required|string|max:250', 'weights' => 'required|array:'.implode(',', array_keys(Relevance::WEIGHTS)), 'weights.*' => 'required|integer|between:0,100']);
        if (count($data['weights']) !== count(Relevance::WEIGHTS) || array_sum($data['weights']) !== 100) {
            throw ValidationException::withMessages(['weights' => __('app.weights_total')]);
        }
        $this->rules->publish(array_map(intval(...), $data['weights']), $data['note'], $request->user('admin')?->id);

        return back()->with('success', __('app.saved'));
    }

    public function addPhrase(Request $request): RedirectResponse
    {
        $data = $request->validate(['work_type_code' => 'required|exists:work_types,code', 'phrase' => 'required|string|min:2|max:120', 'negative' => 'required|boolean']);
        WorkTypePhrase::query()->updateOrCreate(['work_type_code' => $data['work_type_code'], 'phrase' => trim($data['phrase'])], ['negative' => $data['negative']]);

        return $this->phrasesChanged($request, '+ '.$data['phrase']);
    }

    public function deletePhrase(WorkTypePhrase $phrase, Request $request): RedirectResponse
    {
        $phrase->delete();

        return $this->phrasesChanged($request, '- '.$phrase->phrase);
    }

    /** Shows what the dictionary makes of a title before anything is saved. */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate(['title' => 'required|string|max:1000', 'phrase' => 'nullable|string|max:120', 'work_type_code' => 'nullable|exists:work_types,code']);
        $phrases = $this->rules->active()->phrases;
        if (filled($data['phrase'] ?? null) && filled($data['work_type_code'] ?? null)) {
            $phrases[] = ['phrase' => $data['phrase'], 'type' => $data['work_type_code'], 'negative' => false];
        }

        return response()->json((new WorkTypeClassifier($phrases))->classify($data['title']));
    }

    public function rollback(RuleVersion $version): RedirectResponse
    {
        // The phrase table follows, so the next edit starts from the restored rules.
        WorkTypePhrase::query()->delete();
        foreach ($version->phrases as $phrase) {
            WorkTypePhrase::query()->create(['work_type_code' => $phrase['type'], 'phrase' => $phrase['phrase'], 'negative' => $phrase['negative']]);
        }
        $this->rules->activate($version);

        return back()->with('success', __('app.saved'));
    }

    public function addAlias(Request $request): RedirectResponse
    {
        $data = $request->validate(['alias' => 'required|string|max:80', 'district_code' => 'required|exists:districts,code']);
        DistrictAlias::query()->updateOrCreate(['alias' => mb_strtolower(trim($data['alias']))], ['district_code' => $data['district_code']]);
        Tender::query()->whereNull('district_code')->where('district_text', $data['alias'])->update(['district_code' => $data['district_code']]);

        return back()->with('success', __('app.saved'));
    }

    public function saveTemplate(StdTemplate $template, Request $request): RedirectResponse
    {
        $definition = $this->definition($request);
        $version = (int) $template->versions()->max('version') + 1;
        $template->versions()->create(['version' => $version, 'definition' => $definition, 'created_by' => $request->user('admin')?->id]);
        $template->update(['active_version' => $version]);
        $this->rules->forget();

        return back()->with('success', __('app.saved'));
    }

    public function activateTemplate(StdTemplate $template, Request $request): RedirectResponse
    {
        $data = $request->validate(['version' => ['required', Rule::exists('std_template_versions', 'version')->where('std_template_id', $template->id)]]);
        $template->update(['active_version' => $data['version']]);
        $this->rules->forget();

        return back()->with('success', __('app.saved'));
    }

    public function testTemplate(Request $request): JsonResponse
    {
        $request->validate(['text' => 'required|string|max:100000']);

        return response()->json(TdsParser::parse([['page' => 1, 'text' => $request->string('text')->toString()]], $this->definition($request)['fields']));
    }

    /** @return array<string, mixed> */
    private function definition(Request $request): array
    {
        $request->validate(['definition' => ['required', 'json', 'max:20000', function (string $attribute, string $value, Closure $fail): void {
            $data = json_decode($value, true);
            $fieldsOk = is_array($data['fields'] ?? null) && collect($data['fields'])->every(fn ($field): bool => is_array($field) && preg_match('/^\d+\.\d+(\(\w\))?$/', $field['clause'] ?? '') === 1
                && in_array($field['type'] ?? null, ['money', 'years', 'count', 'list'], true) && in_array($field['key'] ?? null, ['experience_years', 'similar_count', 'similar_contract', 'turnover', 'liquid_assets', 'capacity', 'personnel', 'equipment', 'enlistment', 'documents'], true));
            $rangesOk = is_array($data['guidance'] ?? null) && is_bool($data['guidance']['jv']['allowed'] ?? null)
                && collect($data['guidance'])->except('jv')->every(fn ($range): bool => is_array($range) && count($range) === 3 && is_numeric($range[1]) && is_numeric($range[2]) && $range[1] <= $range[2]);
            if (! $fieldsOk || ! $rangesOk) {
                $fail(__('app.template_invalid'));
            }
        }]]);

        return json_decode($request->input('definition'), true);
    }

    private function phrasesChanged(Request $request, string $note): RedirectResponse
    {
        $this->rules->publish($this->rules->active()->weights, mb_substr($note, 0, 250), $request->user('admin')?->id);
        ReclassifyTenders::dispatch();

        return back()->with('success', __('app.saved'));
    }
}

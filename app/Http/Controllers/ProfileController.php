<?php

namespace App\Http\Controllers;

use App\Modules\Billing\Trials;
use App\Modules\Companies\Completeness;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Companies\MoneyInput;
use App\Modules\Companies\ProfileSections;
use App\Modules\Matching\MatchCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(private CurrentCompany $current) {}

    public function show(Completeness $completeness): Response
    {
        $company = $this->current->get();
        $items = [];
        foreach (ProfileSections::MODELS as $section => $model) {
            $items[$section] = $model::query()->orderByDesc($section === 'turnovers' ? 'financial_year' : 'id')->get()->makeHidden(['company_id', 'created_at', 'updated_at']);
        }

        return Inertia::render('profile', [
            'company_names' => $company->only(['name', 'name_en']),
            'profile' => $company->profile?->makeHidden(['id', 'company_id', 'created_at', 'updated_at']),
            'items' => $items,
            'completeness' => $completeness->of($company),
            ...TenderController::lists(),
        ]);
    }

    /** Each part of the guided setup posts only its own fields, so every step saves by itself. */
    public function update(Request $request, Trials $trials): RedirectResponse
    {
        $money = ['sometimes', 'nullable', new MoneyInput];
        $rules = [
            'name' => 'sometimes|required|string|max:250', 'name_en' => 'sometimes|nullable|string|max:250',
            'business_type' => 'sometimes|nullable|in:proprietorship,partnership,limited,other', 'founded_on' => 'sometimes|nullable|date_format:Y-m-d|before:tomorrow',
            'trade_licence' => 'sometimes|nullable|string|max:100', 'tin' => 'sometimes|nullable|string|max:30', 'bin' => 'sometimes|nullable|string|max:30', 'egp_expires_on' => 'sometimes|nullable|date_format:Y-m-d',
            'best_year_value' => $money, 'min_value' => $money, 'max_value' => $money,
            'has_enlistment' => 'sometimes|nullable|boolean', 'has_ongoing_work' => 'sometimes|nullable|boolean', 'debarred' => 'sometimes|nullable|boolean', 'in_litigation' => 'sometimes|nullable|boolean',
            'districts' => 'sometimes|array|max:64', 'districts.*' => 'exists:districts,code', 'work_types' => 'sometimes|array|max:13', 'work_types.*' => 'exists:work_types,code',
            'methods' => 'sometimes|array|max:10', 'methods.*' => 'in:OTM,LTM,OSTETM,RFQ,RFQU,RFQL', 'min_days' => 'sometimes|required|integer|between:0,60',
        ];
        $data = ProfileSections::clean($request->validate($rules), $rules);
        $company = $this->current->get();
        $company->update(array_intersect_key($data, array_flip(['name', 'name_en'])) + (array_key_exists('bin', $data) ? ['bin_hash' => Trials::binHash($data['bin'])] : []));
        $company->profile()->updateOrCreate([], array_diff_key($data, array_flip(['name', 'name_en'])));
        if (array_key_exists('bin', $data)) {
            $trials->recheck($company);
        }

        return $this->changed();
    }

    public function storeItem(string $section, Request $request): RedirectResponse
    {
        $rules = ProfileSections::rules($section);
        $data = ProfileSections::clean($request->validate($rules), $rules);
        $model = ProfileSections::MODELS[$section];
        abort_if($model::query()->count() >= 200, 422);
        // One figure per year: entering it again corrects it.
        $section === 'turnovers' ? $model::query()->updateOrCreate(['financial_year' => $data['financial_year']], $data) : $model::query()->create($data);

        return $this->changed();
    }

    public function updateItem(string $section, int $item, Request $request): RedirectResponse
    {
        $rules = ProfileSections::rules($section);
        ProfileSections::MODELS[$section]::query()->findOrFail($item)->update(ProfileSections::clean($request->validate($rules), $rules));

        return $this->changed();
    }

    public function destroyItem(string $section, int $item): RedirectResponse
    {
        ProfileSections::MODELS[$section]::query()->findOrFail($item)->delete();

        return $this->changed();
    }

    private function changed(): RedirectResponse
    {
        MatchCompany::dispatch($this->current->idOrFail());

        return back()->with('success', __('app.saved'));
    }
}

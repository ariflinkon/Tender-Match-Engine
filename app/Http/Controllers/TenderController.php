<?php

namespace App\Http\Controllers;

use App\Modules\Companies\CapabilityBuilder;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Companies\Models\CompanyDocument;
use App\Modules\Documents\Models\DocumentAnalysis;
use App\Modules\Documents\SubmissionGuide;
use App\Modules\Matching\Matcher;
use App\Modules\Matching\Models\MatchResult;
use App\Modules\Pipeline\Models\SavedFilter;
use App\Modules\Pipeline\Models\TrackedTender;
use App\Modules\Tenders\Models\District;
use App\Modules\Tenders\Models\Tender;
use App\Modules\Tenders\Models\WorkType;
use App\Modules\Tenders\TenderPresenter;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TenderController extends Controller
{
    private const FILTERS = [
        'q' => 'nullable|string|max:100', 'district' => 'nullable|string|max:40', 'work_type' => 'nullable|string|max:40', 'method' => 'nullable|string|max:12',
        'verdict' => 'nullable|in:LIKELY,GAP_LIKELY,NEEDS_DOC,BLOCKED', 'days' => 'nullable|integer|between:1,90', 'min' => 'nullable|string|max:40', 'max' => 'nullable|string|max:40',
        'nature' => 'nullable|in:Works,Goods,Services', 'scope' => 'nullable|in:matched,tracked,all,closed', 'sort' => 'nullable|in:score,closing,newest',
    ];

    public function index(Request $request, CurrentCompany $current): Response
    {
        $filters = $request->validate(self::FILTERS);
        $scope = $filters['scope'] ?? 'matched';
        $query = Tender::query()->with(['estimate', 'workTypes'])->select('tenders.*')
            ->leftJoin('match_results', fn ($join) => $join->on('match_results.tender_id', '=', 'tenders.id')->where('match_results.company_id', $current->idOrFail()))
            // Only Works tenders are matched. The full list has the others too.
            ->when($scope === 'matched' ? 'Works' : ($filters['nature'] ?? null), fn ($q, string $nature) => $nature === 'Services' ? $q->whereNotIn('nature', ['Works', 'Goods']) : $q->where('nature', $nature));
        match ($scope) {
            'closed' => $query->where(fn ($closed) => $closed->where('closes_at', '<=', now())->orWhere('status', '!=', 'Live')),
            default => $query->open(),
        };
        if ($scope === 'matched') {
            $query->whereNotNull('match_results.id');
        } elseif ($scope === 'tracked') {
            $query->whereIn('tenders.id', TrackedTender::query()->select('tender_id'));
        }

        $like = fn (string $text): string => '%'.addcslashes($text, '%_\\').'%';
        $amount = fn (string $key): ?string => ($value = Money::parse($filters[$key] ?? null)) === null ? null : (string) $value;
        $query->when($filters['q'] ?? null, fn ($q, string $text) => $q->where(fn ($any) => $any->whereLike('title', $like($text))->orWhereLike('office', $like($text))->orWhereLike('organisation', $like($text))->orWhere('external_id', Money::toEnglishDigits($text))))
            ->when($filters['district'] ?? null, fn ($q, string $code) => $q->where('district_code', $code))
            ->when($filters['method'] ?? null, fn ($q, string $method) => $q->where('method', $method))
            ->when($filters['verdict'] ?? null, fn ($q, string $verdict) => $q->where('match_results.verdict', $verdict))
            ->when($filters['days'] ?? null, fn ($q, string $days) => $q->where('closes_at', '<', now()->addDays((int) $days)))
            ->when($filters['work_type'] ?? null, fn ($q, string $code) => $q->whereHas('workTypes', fn ($type) => $type->where(['work_type_code' => $code, 'from_category' => false])))
            ->when($amount('min'), fn ($q, string $min) => $q->whereHas('estimate', fn ($estimate) => $estimate->where('amount', '>=', $min)))
            ->when($amount('max'), fn ($q, string $max) => $q->whereHas('estimate', fn ($estimate) => $estimate->where('amount', '<=', $max)));
        match ($filters['sort'] ?? ($scope === 'matched' ? 'score' : 'closing')) {
            'score' => $query->orderByDesc('match_results.score')->orderBy('closes_at'),
            'newest' => $query->orderByDesc('published_at'),
            default => $query->orderBy('closes_at', $scope === 'closed' ? 'desc' : 'asc'),
        };

        $page = $query->orderBy('tenders.id')->paginate(20)->withQueryString();
        $ids = collect($page->items())->pluck('id');
        $matches = MatchResult::query()->with('checks')->whereIn('tender_id', $ids)->get()->keyBy('tender_id');
        $tracked = TrackedTender::query()->whereIn('tender_id', $ids)->pluck('tender_id')->flip();

        return Inertia::render('tenders/index', [
            'rows' => $page->through(fn (Tender $tender): array => TenderPresenter::row($tender, $current->isReadOnly() ? null : $matches->get($tender->id), $tracked->has($tender->id))),
            'filters' => ['scope' => $scope, ...array_filter($filters, fn ($value): bool => $value !== null)],
            'saved' => SavedFilter::query()->where('user_id', $request->user()->id)->get(['id', 'name', 'filters']),
            ...self::lists(),
        ]);
    }

    /** @return array<string, mixed> */
    public static function lists(): array
    {
        return ['districts' => fn () => District::query()->orderBy('name_en')->get(), 'workTypes' => fn () => WorkType::query()->get()];
    }

    public function show(Tender $tender, CurrentCompany $current, Matcher $matcher, SubmissionGuide $guide): Response
    {
        if ($current->isReadOnly()) {
            return Inertia::render('tenders/locked', ['tender' => [...$tender->only(['id', 'external_id', 'title', 'nature', 'district_text']), 'closes_at' => $tender->closes_at->toIso8601String()]]);
        }
        $company = $current->get();
        $match = $tender->nature === 'Works' && $tender->detail_fetched_at !== null ? $matcher->matchTender($company, $tender) : null;
        $tracked = TrackedTender::query()->where('tender_id', $tender->id)->first();
        $tracked?->update(['seen_version' => (int) $tender->versions()->max('version')]);
        $tender->load(['estimate', 'workTypes', 'lots', 'versions']);

        return Inertia::render('tenders/show', [
            'tender' => TenderPresenter::detail($tender),
            'guide' => $tender->nature === 'Works' ? $guide->for($tender) : null,
            'match' => $match === null ? null : [
                ...$match->only(['id', 'score', 'factors', 'verdict', 'reason', 'document_type', 'rule_version']), 'checks' => $match->checks->map(TenderPresenter::check(...)),
                'at' => $match->updated_at->toIso8601String(), 'reported' => $match->reported_at !== null,
            ],
            'tracked' => $tracked?->only(['id', 'stage']),
            'analyses' => DocumentAnalysis::query()->where('tender_id', $tender->id)->latest('id')->get(['id', 'verdict', 'status', 'created_at']),
            // Papers that run out before this tender closes.
            'expiring' => CompanyDocument::query()->whereNotNull('expires_on')->where('expires_on', '<', $tender->closes_at->setTimezone('Asia/Dhaka')->toDateString())->orderBy('expires_on')->get(['id', 'type', 'label', 'expires_on']),
        ]);
    }

    public function track(Tender $tender, Request $request): RedirectResponse
    {
        $this->save($tender, $request);

        return back()->with('success', __('app.tracked'));
    }

    /** Saves the tender and turns what is still missing into dated tasks. Tasks that are there already stay as they are. */
    public function plan(Tender $tender, Request $request, SubmissionGuide $guide): RedirectResponse
    {
        $item = $this->save($tender, $request);
        $tender->load('workTypes');
        foreach ($guide->tasks($tender) as $task) {
            $item->checklist()->firstOrCreate(['label' => $task['label']], $task);
        }

        return redirect()->route('pipeline.show', $item)->with('success', __('app.planned'));
    }

    private function save(Tender $tender, Request $request): TrackedTender
    {
        return TrackedTender::query()->firstOrCreate(['tender_id' => $tender->id], [
            'owner_id' => $request->user()->id,
            // Banks update payments at the end of the day, so the deposit is due a day early.
            'security_deadline' => ($tender->security_last_at ?? $tender->closes_at)->subDay(),
            'seen_version' => (int) $tender->versions()->max('version'),
        ]);
    }

    public function untrack(Tender $tender): RedirectResponse
    {
        TrackedTender::query()->where('tender_id', $tender->id)->delete();

        return back()->with('success', __('app.untracked'));
    }

    public function report(Tender $tender, Request $request): RedirectResponse
    {
        $data = $request->validate(['note' => 'required|string|max:500']);
        MatchResult::query()->where('tender_id', $tender->id)->firstOrFail()->update(['reported_at' => now(), 'report_note' => $data['note'], 'report_closed_at' => null]);

        return back()->with('success', __('app.reported'));
    }

    public function capacity(CurrentCompany $current, CapabilityBuilder $capabilities): Response
    {
        $capability = $capabilities->build($current->get());

        return Inertia::render('capacity', [
            'bestYear' => $capability->bestYear?->__toString(),
            'commitments' => array_map(fn (array $item): array => ['remaining' => (string) $item['remaining'], 'months_left' => $item['months_left']], $capability->commitments ?? []),
        ]);
    }

    public function saveFilter(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:80', 'filters' => 'required|array', ...collect(self::FILTERS)->mapWithKeys(fn ($rule, $key): array => ["filters.$key" => $rule])->all()]);
        SavedFilter::query()->create(['user_id' => $request->user()->id, ...$data]);

        return back()->with('success', __('app.saved'));
    }

    public function deleteFilter(SavedFilter $filter, Request $request): RedirectResponse
    {
        abort_unless($filter->user_id === $request->user()->id, 404);
        $filter->delete();

        return back();
    }
}

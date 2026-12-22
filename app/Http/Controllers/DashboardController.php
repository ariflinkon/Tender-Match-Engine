<?php

namespace App\Http\Controllers;

use App\Modules\Alerts\DailyBrief;
use App\Modules\Companies\Completeness;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Companies\Models\CompanyDocument;
use App\Modules\Matching\Models\MatchResult;
use App\Modules\Matching\Models\RequirementCheck;
use App\Modules\Pipeline\Models\TrackedTender;
use App\Modules\Tenders\Models\Tender;
use App\Modules\Tenders\TenderPresenter;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(CurrentCompany $current, Completeness $completeness, DailyBrief $brief): Response
    {
        $tracked = TrackedTender::query()->pluck('tender_id')->flip();
        $matches = MatchResult::query()->with(['checks', 'tender.estimate', 'tender.workTypes'])->whereIn('tender_id', Tender::query()->open()->select('id'))
            ->where('verdict', '!=', 'BLOCKED')->orderByDesc('score')->orderBy('id')->limit(10)->get();
        $counts = $brief->build($current->get());

        return Inertia::render('dashboard', [
            'rows' => $matches->map(fn (MatchResult $match): array => TenderPresenter::row($match->tender, $current->isReadOnly() ? null : $match, $tracked->has($match->tender_id))),
            'total' => MatchResult::query()->whereIn('tender_id', Tender::query()->open()->select('id'))->count(),
            'counts' => ['closing' => $counts['closing'], 'amended' => $counts['amended'], 'expiring' => $counts['expiring']],
            'closing' => TrackedTender::query()->with(['tender.estimate', 'tender.workTypes'])->whereIn('tender_id', Tender::query()->open()->where('closes_at', '<', now()->addDays(14))->select('id'))->get()->sortBy('tender.closes_at')->take(5)->values()
                ->map(fn (TrackedTender $item): array => TenderPresenter::row($item->tender, null, true)),
            'documents' => CompanyDocument::query()->whereBetween('expires_on', [today()->toDateString(), today()->addDays(30)->toDateString()])->orderBy('expires_on')->limit(5)->get(['id', 'type', 'label', 'expires_on']),
            'completeness' => $completeness->of($current->get()),
            // The missing figure that would settle the most tenders.
            'unlock' => RequirementCheck::query()->where('status', 'missing')->whereIn('match_result_id', MatchResult::query()->select('id'))->selectRaw('`key`, count(*) as total')->groupBy('key')->orderByDesc('total')->first(),
        ]);
    }
}

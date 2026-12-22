<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\Models\AuditLog;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Ingestion\CircuitBreaker;
use App\Modules\Ingestion\Collector;
use App\Modules\Ingestion\ManualImport;
use App\Modules\Ingestion\Models\ParseFailure;
use App\Modules\Ingestion\Models\SourceRun;
use App\Modules\Ingestion\ParseFailed;
use App\Modules\Ingestion\Sources\EgpPublicSource;
use App\Modules\Matching\Models\MatchResult;
use App\Modules\Tenders\Models\Tender;
use App\Modules\Tenders\TenderPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Overview, collector, data quality and match review. */
class OperationsController extends Controller
{
    public function overview(EgpPublicSource $portal): Response
    {
        $month = now('Asia/Dhaka')->startOfMonth()->utc();

        return Inertia::render('admin/overview', [
            'stats' => [
                'trials_new' => Subscription::query()->where('is_trial', true)->where('starts_at', '>', now()->subWeek())->count(),
                'plans_active' => Subscription::query()->where('is_trial', false)->where('ends_at', '>', now())->count(),
                'revenue_month' => (string) Payment::query()->where('status', 'paid')->where('paid_at', '>=', $month)->sum('amount'),
                'expiring_soon' => Subscription::query()->whereBetween('ends_at', [now(), now()->addDays(7)])->count(),
                'tenders_open' => Tender::query()->open()->where('nature', 'Works')->count(),
                'reports_open' => MatchResult::query()->withoutGlobalScopes()->whereNotNull('reported_at')->whereNull('report_closed_at')->count(),
            ],
            'collector' => $portal->health(),
        ]);
    }

    public function collector(EgpPublicSource $portal): Response
    {
        return Inertia::render('admin/collector', ['health' => $portal->health(), 'runs' => SourceRun::query()->latest('id')->limit(30)->get()->makeHidden('cursor')]);
    }

    public function switchCollector(Request $request, CircuitBreaker $circuit): RedirectResponse
    {
        $data = $request->validate(['action' => 'required|in:pause,resume', 'reason' => 'required|string|min:5|max:250']);
        $circuit->{$data['action']}(EgpPublicSource::NAME, $data['reason'], $request->user('admin')->id);

        return back()->with('success', __('app.saved'));
    }

    public function startRun(Request $request, Collector $collector): RedirectResponse
    {
        $data = $request->validate(['kind' => 'required|in:sweep,light,recheck,amendments']);
        $run = $collector->start($data['kind']);

        return $run === null ? back()->with('error', __('app.collector_busy')) : back()->with('success', __('app.collector_started'));
    }

    public function quality(): Response
    {
        return Inertia::render('admin/quality', [
            'failures' => ParseFailure::query()->whereNull('resolved_at')->latest('id')->limit(100)->get(),
            'uncertain' => Tender::query()->open()->where('nature', 'Works')->whereHas('estimate', fn ($query) => $query->whereIn('confidence', ['unit_uncertain', 'probable']))->with(['estimate.package'])->limit(100)->get()
                ->map(fn (Tender $tender): array => [...$tender->only(['id', 'external_id', 'title', 'package_no', 'security_amount']), 'estimate' => $tender->estimate->only(['amount', 'listed_cost', 'confidence']), 'package' => $tender->estimate->package?->only(['package_no', 'description'])]),
            'unclassified' => Tender::query()->open()->where('nature', 'Works')->whereNotNull('detail_fetched_at')->whereDoesntHave('workTypes', fn ($query) => $query->where('from_category', false))->limit(100)->get(['id', 'external_id', 'title']),
            'estimates' => Tender::query()->where('nature', 'Works')->join('tender_estimates', 'tender_estimates.tender_id', '=', 'tenders.id')->groupBy('confidence')->selectRaw('confidence, count(*) as total')->pluck('total', 'confidence'),
        ]);
    }

    /** Reads the stored page again, after a parser fix. */
    public function retryFailure(ParseFailure $failure, ManualImport $import): RedirectResponse
    {
        try {
            $import->reparse($failure);
        } catch (ParseFailed $error) {
            return back()->with('error', $error->getMessage());
        }

        return back()->with('success', __('app.saved'));
    }

    public function dismissFailure(ParseFailure $failure): RedirectResponse
    {
        $failure->update(['resolved_at' => now()]);

        return back();
    }

    public function import(Request $request, ManualImport $import): RedirectResponse
    {
        $request->validate(['file' => 'required|file|max:5120|extensions:csv,html,htm,txt']);
        $file = $request->file('file');
        try {
            $count = strtolower($file->getClientOriginalExtension()) === 'csv' ? $import->csv($file->getContent()) : $import->notice($file->getContent());
        } catch (ParseFailed $error) {
            throw ValidationException::withMessages(['file' => $error->getMessage()]);
        }

        return back()->with('success', __('app.imported', ['count' => $count]));
    }

    public function matches(Request $request): Response
    {
        $open = $request->boolean('all') ? MatchResult::query() : MatchResult::query()->whereNotNull('reported_at')->whereNull('report_closed_at');

        return Inertia::render('admin/matches', [
            'rows' => $open->withoutGlobalScopes()->with(['tender:id,external_id,title', 'company:id,name'])->latest('updated_at')->paginate(30)->withQueryString()
                ->through(fn (MatchResult $match): array => [...$match->only(['id', 'score', 'verdict', 'reason', 'report_note']), 'company' => $match->company->name, 'tender' => $match->tender->title]),
            'all' => $request->boolean('all'),
        ]);
    }

    /** The full reasoning. The company's own figures stay hidden here; support view needs consent. */
    public function match(int $match): Response
    {
        $row = MatchResult::query()->withoutGlobalScopes()->with(['tender.estimate', 'tender.workTypes', 'tender.lots', 'tender.versions', 'checks', 'company:id,name'])->findOrFail($match);

        return Inertia::render('admin/match', [
            'match' => [...$row->only(['id', 'score', 'factors', 'verdict', 'reason', 'document_type', 'rule_version', 'input_hash', 'report_note']), 'reported' => $row->reported_at !== null && $row->report_closed_at === null, 'company' => $row->company->name,
                'checks' => $row->checks->map(fn ($check): array => $check->only(['key', 'clause', 'min', 'max', 'status', 'source', 'confidence']))],
            'phrases' => $row->tender->workTypes, 'tender' => TenderPresenter::detail($row->tender),
        ]);
    }

    public function closeReport(int $match): RedirectResponse
    {
        MatchResult::query()->withoutGlobalScopes()->findOrFail($match)->update(['report_closed_at' => now()]);

        return redirect()->route('admin.matches');
    }

    public function security(Request $request): Response
    {
        return Inertia::render('admin/security', [
            'admins' => User::query()->whereNotNull('admin_role')->get(['id', 'name', 'email', 'admin_role', 'two_factor_confirmed_at']),
            'log' => AuditLog::query()->when($request->query('event'), fn ($query, string $event) => $query->where('event', 'like', addcslashes($event, '%_\\').'%'))->latest('id')->paginate(50)->withQueryString(),
            'event' => $request->query('event', ''),
        ]);
    }
}

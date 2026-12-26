<?php

namespace App\Modules\Ingestion;

use App\Modules\Alerts\AdminNotifier;
use App\Modules\Estimates\EstimateResolver;
use App\Modules\Ingestion\Models\ParseFailure;
use App\Modules\Ingestion\Models\RawPage;
use App\Modules\Ingestion\Models\SourceRun;
use App\Modules\Ingestion\Parsers\NoticeParser;
use App\Modules\Ingestion\Sources\EgpPublicSource;
use App\Modules\Tenders\Models\Tender;
use App\Modules\Tenders\TenderWriter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Works through a run in short turns, because the host allows no permanent worker.
 * The scheduler calls work() every minute, and the run's cursor says where to go on.
 */
final class Collector
{
    public function __construct(
        private EgpPublicSource $portal,
        private CircuitBreaker $circuit,
        private TenderWriter $writer,
        private EstimateResolver $estimates,
        private AdminNotifier $admins,
    ) {}

    /** @param string $kind sweep, light, recheck, amendments or backfill */
    public function start(string $kind): ?SourceRun
    {
        // The backfill takes days and works only while nothing else does, so it holds no other run back.
        $sameLane = SourceRun::query()->where('status', 'running')->where('kind', $kind === 'backfill' ? '=' : '!=', 'backfill');
        if ($this->circuit->state(EgpPublicSource::NAME)->circuit !== 'running' || $sameLane->exists()) {
            return null;
        }
        $cursor = match ($kind) {
            'sweep', 'light' => ['page' => 1, 'last_page' => config($kind === 'light' ? 'collector.light_pages' : 'collector.max_list_pages'), 'queue' => [],
                // The daytime checks read a few pages only, so the night goes back past them to where the last whole pass began.
                'since' => $kind === 'sweep' ? SourceRun::query()->where('kind', 'sweep')->where('status', 'done')->latest('id')->first()?->created_at?->toIso8601String() ?? '' : null],
            'backfill' => $this->unfinishedBackfill()?->cursor ?? ['page' => 1, 'last_page' => PHP_INT_MAX, 'queue' => []],
            // Tracked tenders and those closing within a week, then nothing else.
            'recheck' => ['page' => null, 'queue' => Tender::query()->open()->where('source', EgpPublicSource::NAME)->where('nature', 'Works')->where('detail_fetched_at', '<', now()->subHours(12))
                ->where(fn ($query) => $query->where('closes_at', '<', now()->addDays(7))->orWhereIn('id', DB::table('tracked_tenders')->select('tender_id')))->pluck('external_id')->all()],
            'amendments' => ['page' => null, 'queue' => Tender::query()->open()->where('source', EgpPublicSource::NAME)->where('nature', 'Works')->where('detail_fetched_at', '<', now()->subDays(2))->pluck('external_id')->all()],
        };

        return SourceRun::query()->create(['source' => EgpPublicSource::NAME, 'kind' => $kind, 'cursor' => $cursor]);
    }

    /** Reads the older pages of the list once, for tenders that opened before we began to collect. */
    public function startBackfill(): ?SourceRun
    {
        return SourceRun::query()->where('kind', 'backfill')->where('status', 'done')->exists() ? null : $this->start('backfill');
    }

    /** A backfill that was stopped goes on where it was. */
    private function unfinishedBackfill(): ?SourceRun
    {
        $last = SourceRun::query()->where('kind', 'backfill')->latest('id')->first();

        return $last?->status === 'done' ? null : $last;
    }

    /** One turn of at most the configured seconds. Safe to run twice: a finished item is skipped or gives the same result. */
    public function work(): void
    {
        $run = SourceRun::query()->where('status', 'running')->orderByRaw("case when kind = 'backfill' then 1 else 0 end")->oldest('id')->first();
        $isBackfill = $run?->kind === 'backfill';
        if ($run === null || ($isBackfill && $this->portal->requestsLeft() <= config('collector.backfill_leaves'))) {
            return;
        }
        if (! $isBackfill && $run->created_at->lt(now()->subHours(6))) {
            $this->finish($run, 'ended', 'Took more than 6 hours');

            return;
        }
        $until = now()->addSeconds(config('collector.job_seconds') - config('collector.delay_seconds') - 5);
        try {
            while (now()->lt($until)) {
                if (! $this->step($run)) {
                    $this->finish($run, 'done');

                    return;
                }
            }
        } catch (CollectorStopped $stop) {
            $this->finish($run, 'stopped', $stop->getMessage());
        } catch (CollectorWaiting $wait) {
            if ($wait->getCode() > count(config('collector.backoff_minutes')) || ! $isBackfill && str_contains($wait->getMessage(), 'daily request cap')) {
                $this->finish($run, 'ended', $wait->getMessage());
            }
        } catch (Throwable $error) {
            // Left running, the next turn would ask the portal for the same page again, every minute.
            report($error);
            $this->finish($run, 'ended', 'Stopped by an error in the app: '.class_basename($error));
            $this->admins->send('টেন্ডার সংগ্রহ থেমে গেছে', "রান {$run->id} একটি ভুলের কারণে শেষ করা হয়েছে। পরের নির্ধারিত সময়ে আবার শুরু হবে।", "run-error:{$run->id}");
        }
    }

    /** @return bool false when nothing is left */
    private function step(SourceRun $run): bool
    {
        $cursor = $run->cursor;
        // Details first, so a stop leaves whole tenders behind and not only list rows.
        if ($cursor['queue'] !== []) {
            $id = $cursor['queue'][0];
            try {
                $this->detail($id);
                $run->found++;
            } catch (ParseFailed) {
                $run->failed++;
            } catch (QueryException $error) {
                report($error);
                $run->failed++;
            }
            array_shift($cursor['queue']);
            $run->pages++;
            $run->cursor = $cursor;
            $run->save();

            return true;
        }
        if ($cursor['page'] === null || $cursor['page'] > $cursor['last_page']) {
            return false;
        }
        try {
            $list = $this->portal->discover($cursor['page']);
        } catch (ParseFailed) {
            // A changed list layout would fail on every page, so stop reading it.
            $run->failed++;
            $this->finish($run, 'ended', 'The tender list could not be read');

            return true;
        }
        $known = 0;
        $since = $cursor['since'] ?? null;
        $isBackfill = $run->kind === 'backfill';
        foreach ($list['rows'] as $row) {
            if ($isBackfill && $row['closes_at']->isPast()) {
                continue;
            }
            try {
                $tender = $this->writer->saveListRow(EgpPublicSource::NAME, $row);
            } catch (QueryException $error) {
                // One tender that cannot be saved must not hold back the others.
                report($error);
                $run->failed++;

                continue;
            }
            $known += $tender->wasRecentlyCreated || ($since !== null && ($since === '' || $tender->created_at->gte($since))) ? 0 : 1;
            if ($row['nature'] === 'Works' && $this->writer->looksStale($tender, $row)) {
                $cursor['queue'][] = $row['external_id'];
            }
        }
        // A page of tenders from before then means the new ones are done. The list has the newest first.
        $reachedKnown = $list['rows'] !== [] && ($isBackfill
            ? max(array_column($list['rows'], 'published_at'))->lt(now()->subDays(config('collector.backfill_days')))
            : $known === count($list['rows']));
        $cursor['page'] = $reachedKnown || $cursor['page'] >= $list['total_pages'] ? null : $cursor['page'] + 1;
        $run->pages++;
        $run->cursor = $cursor;
        $run->save();

        return true;
    }

    public function detail(string $externalId): Tender
    {
        $tender = $this->writer->saveNotice(EgpPublicSource::NAME, $this->portal->fetchNotice($externalId), NoticeParser::VERSION);
        try {
            $this->estimates->resolve($tender);
        } catch (ParseFailed) {
            $this->estimates->resolve($tender, mayFetch: false);
        }

        return $tender;
    }

    private function finish(SourceRun $run, string $status, ?string $note = null): void
    {
        if ($run->status !== 'running') {
            return;
        }
        $run->update(['status' => $status, 'note' => $note === null ? null : mb_substr($note, 0, 250), 'finished_at' => now()]);
        if ($run->pages >= 20 && $run->failed / $run->pages > 0.05) {
            $this->admins->send('অনেক পাতা পড়া যায়নি', "রান {$run->id}: {$run->pages} পাতার মধ্যে {$run->failed}টি পড়া যায়নি।", "parse:{$run->id}");
        }
    }

    /** Daily housekeeping and the "no new tenders" alarm. */
    public function prune(): void
    {
        RawPage::query()->where('created_at', '<', now()->subDays(config('collector.raw_page_days')))->delete();
        ParseFailure::query()->where('created_at', '<', now()->subDays(90))->delete();
        // A finished backfill stays on record, or it would begin again.
        SourceRun::query()->where('created_at', '<', now()->subDays(90))->whereNot(fn ($query) => $query->where('kind', 'backfill')->where('status', 'done'))->delete();
    }

    public function checkSilence(): void
    {
        $state = $this->circuit->state(EgpPublicSource::NAME);
        $newest = Tender::query()->where('source', EgpPublicSource::NAME)->max('created_at');
        // Friday and Saturday are the weekend.
        $isWorkingDay = ! in_array(now('Asia/Dhaka')->dayOfWeek, [5, 6], true);
        if ($state->circuit === 'running' && $isWorkingDay && $newest !== null && now()->diffInHours($newest, true) > 24) {
            $this->admins->send('২৪ ঘণ্টায় নতুন টেন্ডার আসেনি', 'সংগ্রহ চালু আছে, কিন্তু নতুন টেন্ডার পাওয়া যাচ্ছে না।', 'silence:'.now()->toDateString());
        }
    }
}

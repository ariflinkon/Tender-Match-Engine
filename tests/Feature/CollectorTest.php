<?php

use App\Models\User;
use App\Modules\Ingestion\CaptchaDetector;
use App\Modules\Ingestion\CircuitBreaker;
use App\Modules\Ingestion\Collector;
use App\Modules\Ingestion\CollectorStopped;
use App\Modules\Ingestion\CollectorWaiting;
use App\Modules\Ingestion\Models\ParseFailure;
use App\Modules\Ingestion\Models\RawPage;
use App\Modules\Ingestion\Models\SourceRun;
use App\Modules\Ingestion\Parsers\Html;
use App\Modules\Ingestion\Parsers\ListParser;
use App\Modules\Ingestion\Parsers\NoticeParser;
use App\Modules\Ingestion\PortalClient;
use App\Modules\Ingestion\RobotsRules;
use App\Modules\Tenders\Models\Tender;
use App\Modules\Tenders\TenderAmended;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

const LIST_URL = 'https://www.eprocure.gov.bd/TenderDetailsServlet';

beforeEach(function () {
    $this->travelTo('2026-12-10 06:00:00');
    $this->seed(ReferenceSeeder::class);
    Http::preventStrayRequests();
    Sleep::fake(syncWithCarbon: true);
});

function portal(array $changes = []): void
{
    Http::fake([
        '*/TenderDetailsServlet' => Http::response($changes['list'] ?? savedPage('list.html')),
        '*/ViewTender.jsp*' => Http::response($changes['notice'] ?? savedPage('notice.html')),
        '*/SearchServlet' => Http::response($changes['plan'] ?? savedPage('plan.html')),
    ]);
}

function resumeCollector(): void
{
    app(CircuitBreaker::class)->resume('egp', 'test', User::factory()->create()->id);
}

function runCollector(string $kind = 'sweep'): SourceRun
{
    $run = app(Collector::class)->start($kind);
    for ($turn = 0; $turn < 10 && $run->fresh()->status === 'running'; $turn++) {
        app(Collector::class)->work();
    }

    return $run->fresh();
}

function rawText(RawPage $page): string
{
    return gzdecode(base64_decode($page->body));
}

it('A8 stores portal times in UTC', fn () => expect(Html::time('21-Dec-2026 23:00')->toIso8601ZuluString())->toBe('2026-12-21T17:00:00Z')
    ->and(Html::time('31-Feb-2026 10:00'))->toBeNull());

it('A10 keeps a ministry name with a comma whole', function () {
    expect(ListParser::parse(savedPage('list.html'))['rows'][0]['ministry'])->toBe('Ministry of Local Government, Rural Development and Co-operatives');
});

it('reads a notice without the official or contacts', function () {
    $notice = NoticeParser::parse(savedPage('notice.html'), '900001');
    expect($notice)->toMatchArray(['nature' => 'Works', 'method' => 'OTM', 'package_no' => 'PKG-01/W_2026', 'security_amount' => '400000', 'duration_months' => 18, 'app_id' => '777001'])
        ->and(json_encode($notice))->not->toContain('UDAHARON')->not->toContain('01700');
});

it('starts paused and collects nothing until an admin resumes', function () {
    portal();
    expect(app(Collector::class)->start('sweep'))->toBeNull();
    Http::assertNothingSent();
});

it('collects a tender with its estimate', function () {
    portal();
    resumeCollector();
    expect(runCollector()->status)->toBe('done');
    $tender = Tender::query()->where('external_id', '900001')->with(['estimate', 'workTypes', 'lots'])->sole();
    expect($tender->district_code)->toBe('jashore')
        ->and($tender->estimate->only(['amount', 'confidence']))->toMatchArray(['confidence' => 'exact'])
        ->and((float) $tender->estimate->amount)->toBe(17608066.0)
        ->and($tender->workTypes->where('from_category', false)->pluck('work_type_code')->all())->toBe(['roads'])
        ->and($tender->lots)->toHaveCount(1)
        ->and(Tender::query()->where('external_id', '900002')->value('detail_fetched_at'))->toBeNull();
    Http::assertSentCount(3);
    Http::assertSent(fn ($request) => str_starts_with($request->header('User-Agent')[0], 'TenderMatchEngine/'));
});

it('waits at least 3 seconds between requests', function () {
    portal();
    resumeCollector();
    $start = now();
    runCollector();
    expect($start->diffInSeconds(now()))->toBeGreaterThanOrEqual(6);
});

it('A16 records one version and one event for one change', function () {
    Event::fake([TenderAmended::class]);
    portal();
    resumeCollector();
    runCollector();
    $changed = str_replace('21-Dec-2026 23:00', '28-Dec-2026 23:00', savedPage('notice.html'));
    Http::swap(new Factory);
    portal(['notice' => $changed]);
    app(Collector::class)->detail('900001');
    app(Collector::class)->detail('900001');
    $tender = Tender::query()->where('external_id', '900001')->sole();
    expect($tender->versions)->toHaveCount(1)
        ->and($tender->versions[0]->changes)->toBe([['field' => 'closes_at', 'old' => '2026-12-21T17:00:00Z', 'new' => '2026-12-28T17:00:00Z']]);
    Event::assertDispatchedTimes(TenderAmended::class, 1);
});

it('keeps an amended tender open and reads its notice again', function () {
    portal();
    resumeCollector();
    runCollector();
    $words = 'Amendment/Corrigendum issued : 1';
    Http::swap(new Factory);
    portal([
        'list' => str_replace('<label>Live</label>', "<span><blink>$words</blink></span>", savedPage('list.html')),
        'notice' => preg_replace('/(Status\s*:\s*<\/td>\s*<td[^>]*>)\s*Live/', "$1$words", savedPage('notice.html'), count: $replaced),
    ]);
    $run = runCollector();
    expect($replaced)->toBe(1)->and($run->status)->toBe('done')->and($run->failed)->toBe(0)
        ->and(Tender::query()->open()->orderBy('external_id')->pluck('amendment_no', 'external_id')->all())->toBe(['900001' => 1, '900002' => 1]);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'ViewTender.jsp'));
});

it('cuts a status it does not know to the size of its column', fn () => expect(Html::status(str_repeat('Long ', 20))['status'])->toHaveLength(30)
    ->and(Html::status('Cancelled'))->toBe(['status' => 'Cancelled', 'amendment_no' => 0]));

it('passes over a tender the database refuses', function () {
    portal();
    resumeCollector();
    Tender::saving(fn (Tender $tender) => $tender->external_id === '900001' ? throw new QueryException('sqlite', 'insert', [], new PDOException('Data too long')) : null);
    $run = runCollector();
    expect($run->status)->toBe('done')->and($run->failed)->toBe(1)->and(Tender::query()->pluck('external_id')->all())->toBe(['900002']);
    Http::assertSentCount(1);
});

it('ends a run on an unexpected error and does not ask for the same page again', function () {
    portal();
    resumeCollector();
    Tender::saving(fn () => throw new RuntimeException('unexpected'));
    $run = runCollector();
    app(Collector::class)->work();
    expect($run->status)->toBe('ended')->and($run->note)->toContain('RuntimeException');
    Http::assertSentCount(1);
});

it('stops on a refusal and stays stopped', function (int $status) {
    Http::fake(['*' => Http::response('', $status, ['Location' => '/Index.jsp'])]);
    resumeCollector();
    $run = runCollector();
    expect($run->status)->toBe('stopped')->and(app(CircuitBreaker::class)->state('egp')->circuit)->toBe('open');
    $this->travel(3)->days();
    expect(app(Collector::class)->start('light'))->toBeNull();
    expect(fn () => app(PortalClient::class)->fetch('egp', LIST_URL, 'list', '1'))->toThrow(CollectorStopped::class);
    Http::assertSentCount(1);
})->with([401, 403, 429, 302]);

it('stops on a CAPTCHA outside the login form', function () {
    portal(['list' => '<div class="g-recaptcha"></div>'.savedPage('list.html')]);
    resumeCollector();
    expect(runCollector()->status)->toBe('stopped')
        ->and(CaptchaDetector::found(savedPage('notice.html')))->toBeFalse();
});

it('backs off on server errors, then ends the run', function () {
    Http::fake(['*' => Http::response('', 503)]);
    resumeCollector();
    $run = app(Collector::class)->start('sweep');
    foreach ([1, 5, 15, 60, 60] as $index => $minutes) {
        app(Collector::class)->work();
        app(Collector::class)->work();
        Http::assertSentCount($index + 1);
        $this->travel($minutes * 60 + 1)->seconds();
    }
    expect($run->fresh()->status)->toBe('ended')->and(app(CircuitBreaker::class)->state('egp')->circuit)->toBe('running');
});

it('stops at the daily cap', function () {
    config(['collector.daily_cap' => 1]);
    portal();
    resumeCollector();
    $client = app(PortalClient::class);
    $client->fetch('egp', LIST_URL, 'list', '1');
    expect(fn () => $client->fetch('egp', LIST_URL, 'list', '2'))->toThrow(CollectorWaiting::class);
});

it('refuses hosts and paths that are off limits', function (string $url) {
    resumeCollector();
    expect(fn () => app(PortalClient::class)->fetch('egp', $url, 'x', 'x'))->toThrow(InvalidArgumentException::class);
})->with(['https://www.eprocure.gov.bd/LotPckDocs.jsp', 'https://example.com/', 'http://www.eprocure.gov.bd/TenderDetailsServlet', 'https://www.eprocure.gov.bd/resources/common/LotPckDocs.jsp?id=1']);

it('obeys robots.txt when a valid one appears', function () {
    $robots = "User-agent: *\nDisallow: /resources/\nAllow: /resources/common/\n";
    expect(RobotsRules::allows($robots, '/resources/x'))->toBeFalse()->and(RobotsRules::allows($robots, '/resources/common/ViewTender.jsp'))->toBeTrue()
        ->and(RobotsRules::allows(null, '/x'))->toBeTrue()->and(RobotsRules::allows("User-agent: TenderMatchEngine\nDisallow: /", '/x'))->toBeFalse();
    Http::fake(['*/robots.txt' => Http::response("User-agent: *\nDisallow: /"), '*' => Http::response('x')]);
    resumeCollector();
    app(PortalClient::class)->refreshRobots('egp', 'https://www.eprocure.gov.bd/robots.txt');
    expect(fn () => app(PortalClient::class)->fetch('egp', LIST_URL, 'list', '1'))->toThrow(CollectorStopped::class);
});

it('keeps going when one notice cannot be read, and keeps the page', function () {
    portal(['notice' => '<html>new layout</html>']);
    resumeCollector();
    $run = runCollector();
    expect($run->status)->toBe('done')->and($run->failed)->toBe(1)->and(ParseFailure::query()->sole()->reason)->toContain('no external_id')
        ->and(rawText(RawPage::query()->where('kind', 'notice')->sole()))->toContain('new layout');
});

it('reads a notice whose closing label leaves out the words before it', function () {
    $html = str_replace(['Tender/Proposal Closing Date', 'Tender/Proposal Opening Date'], ['<!--Proposal --> Closing<br/>Date', 'Opening<br/>Date'], savedPage('notice.html'));
    $notice = NoticeParser::parse($html, '900001');

    expect($notice['closes_at']->toDateTimeString())->toBe('2026-12-21 17:00:00')
        ->and($notice['opens_at']->toDateTimeString())->toBe('2026-12-22 05:00:00');
});

it('checks e-GP every hour', function () {
    $times = collect(app(Schedule::class)->events())->filter(fn ($event) => str_starts_with((string) $event->description, 'light'))->map(fn ($event) => $event->expression.' '.$event->timezone)->values()->all();

    expect($times)->toBe(array_map(fn (int $hour): string => "0 $hour * * * Asia/Dhaka", range(0, 23)));
});

/** The saved list, said to have nine pages, with the given publishing and closing times. */
function listOf(string $published, string $closes): string
{
    return preg_replace(['/\d{2}-\w{3}-\d{4} \d{2}:\d{2}(?=,<br)/', '/\d{2}-\w{3}-\d{4} \d{2}:\d{2}(?=<\/td)/', '/(totalPages" value=")1/'], [$published, $closes, '${1}9'], savedPage('list.html'));
}

it('reads the older pages once for open tenders, back to the day in config', function () {
    Http::fake([
        '*/TenderDetailsServlet' => Http::sequence()
            ->push(listOf('01-Nov-2026 10:00', '01-Dec-2026 10:00'))
            ->push(listOf('01-Nov-2026 10:00', '21-Dec-2026 23:00'))
            ->push(listOf('01-Oct-2026 10:00', '01-Nov-2026 10:00')),
        '*/ViewTender.jsp*' => Http::response(savedPage('notice.html')),
        '*/SearchServlet' => Http::response(savedPage('plan.html')),
    ]);
    resumeCollector();
    $run = app(Collector::class)->startBackfill();
    app(Collector::class)->work();
    app(Collector::class)->work();
    expect($run->fresh()->status)->toBe('done')->and(Tender::query()->count())->toBe(2)
        ->and(app(Collector::class)->startBackfill())->toBeNull();
    // Three list pages, then one notice and its plan: nothing is asked about closed tenders.
    Http::assertSentCount(5);
});

it('lets every other run go before the backfill, and keeps requests for them', function () {
    portal(['list' => listOf('01-Dec-2026 10:00', '21-Dec-2026 23:00')]);
    resumeCollector();
    $backfill = app(Collector::class)->startBackfill();
    $light = app(Collector::class)->start('light');
    app(Collector::class)->work();
    expect($light->fresh()->pages)->toBeGreaterThan(0)->and($backfill->fresh()->pages)->toBe(0)
        ->and(app(Collector::class)->startBackfill())->toBeNull();
    $light->update(['status' => 'done']);
    config(['collector.daily_cap' => 1010]);
    foreach (range(1, 5) as $turn) {
        app(Collector::class)->work();
    }
    expect($backfill->fresh()->status)->toBe('running')->and($backfill->fresh()->pages)->toBeGreaterThan(0)
        ->and(app(CircuitBreaker::class)->state('egp')->count_today)->toBeLessThan(1010);
});

it('goes on with a stopped backfill where it was', function () {
    resumeCollector();
    SourceRun::query()->create(['source' => 'egp', 'kind' => 'backfill', 'status' => 'stopped', 'cursor' => ['page' => 7, 'last_page' => 99, 'queue' => ['900001']]]);
    expect(app(Collector::class)->startBackfill()->cursor)->toBe(['page' => 7, 'last_page' => 99, 'queue' => ['900001']]);
});

it('reads past the pages a daytime check has seen, back to the last whole pass', function () {
    config(['collector.max_list_pages' => 3, 'collector.light_pages' => 1]);
    portal(['list' => str_replace('<input type="hidden" id="totalPages" value="1">', '<input type="hidden" id="totalPages" value="9">', savedPage('list.html'))]);
    resumeCollector();
    $listed = fn (): int => Http::recorded(fn ($request) => str_contains($request->url(), 'TenderDetailsServlet'))->count();

    // The first whole pass has nothing to compare with, so it reads all it may.
    runCollector();
    expect($listed())->toBe(3);

    // A daytime check stores tenders that are newer than that pass.
    $this->travel(12)->hours();
    Tender::query()->update(['created_at' => now()]);
    runCollector('light');
    expect($listed())->toBe(4);
    $this->travel(1)->hours();
    runCollector();
    expect($listed())->toBe(7);

    // Nothing is newer than the last whole pass, so one page is enough.
    $this->travel(12)->hours();
    runCollector();
    expect($listed())->toBe(8);
});

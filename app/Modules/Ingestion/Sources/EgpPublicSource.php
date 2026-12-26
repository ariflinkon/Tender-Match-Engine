<?php

namespace App\Modules\Ingestion\Sources;

use App\Modules\Estimates\Models\AppPlan;
use App\Modules\Estimates\PackageMatcher;
use App\Modules\Ingestion\CircuitBreaker;
use App\Modules\Ingestion\Models\ParseFailure;
use App\Modules\Ingestion\Models\RawPage;
use App\Modules\Ingestion\Models\SourceRun;
use App\Modules\Ingestion\Models\SourceState;
use App\Modules\Ingestion\ParseFailed;
use App\Modules\Ingestion\Parsers\ListParser;
use App\Modules\Ingestion\Parsers\NoticeParser;
use App\Modules\Ingestion\Parsers\PlanParser;
use App\Modules\Ingestion\PortalClient;
use App\Modules\Tenders\Models\Tender;
use Closure;
use Illuminate\Support\Facades\DB;

/** The e-GP portal's public pages. How each request looks is recorded in docs/PHASE0_REPORT.md. */
final class EgpPublicSource implements TenderSource
{
    public const NAME = 'egp';

    private const HOST = 'https://www.eprocure.gov.bd';

    private const MAX_PLAN_PAGES = 30;

    public function __construct(private PortalClient $client, private CircuitBreaker $circuit) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function discover(int $page): array
    {
        $raw = $this->client->fetch(self::NAME, self::HOST.'/TenderDetailsServlet', 'list', (string) $page, [
            'funName' => 'AllTenders', 'keyword' => '', 'pageNo' => (string) $page, 'size' => '10', 'homeWSearch' => 'homeWSearch', 'approve' => 'false', 'h' => 't',
        ]);

        return $this->parse($raw, ListParser::VERSION, fn (string $html): array => ListParser::parse($html));
    }

    public function fetchNotice(string $externalId): array
    {
        $raw = $this->client->fetch(self::NAME, self::HOST.'/resources/common/ViewTender.jsp?id='.rawurlencode($externalId).'&h=t', 'notice', $externalId);

        return $this->parse($raw, NoticeParser::VERSION, fn (string $html): array => NoticeParser::parse($html, $externalId));
    }

    /** Fetches and caches a whole plan, because one plan holds many packages. */
    public function fetchPlan(string $appId, string $year): AppPlan
    {
        $packages = [];
        $page = 1;
        do {
            $raw = $this->client->fetch(self::NAME, self::HOST.'/SearchServlet', 'plan', "$appId/$year/$page", [
                'action' => 'Search', 'departmentId' => '', 'office' => '0', 'project' => '', 'financialYear' => $year, 'budgetType' => '', 'procNature' => '',
                'procType' => '', 'appId' => $appId, 'appCode' => '', 'pkgNo' => '', 'operation' => '', 'value' => '0', 'value2' => '0',
                'pageNo' => (string) $page, 'size' => '10', 'cpvCat' => '',
            ]);
            $result = $this->parse($raw, PlanParser::VERSION, fn (string $html): array => PlanParser::parse($html, $appId));
            $packages = [...$packages, ...$result['packages']];
        } while (++$page <= min($result['total_pages'], self::MAX_PLAN_PAGES));

        return DB::transaction(function () use ($appId, $year, $packages, $page): AppPlan {
            $plan = AppPlan::query()->updateOrCreate(['app_id' => $appId, 'financial_year' => $year], ['pages' => $page - 1, 'fetched_at' => now()]);
            $plan->packages()->delete();
            foreach ($packages as $package) {
                $plan->packages()->create([
                    'package_no' => mb_substr($package['package_no'], 0, 250), 'package_key' => mb_substr(PackageMatcher::normalise($package['package_no']), 0, 250),
                    'office' => mb_substr($package['office'], 0, 250), 'description' => $package['description'], 'listed_cost' => $package['cost'], 'method' => mb_substr($package['method'], 0, 20),
                ]);
            }

            return $plan->load('packages');
        });
    }

    public function refreshRobots(): void
    {
        $this->client->refreshRobots(self::NAME, self::HOST.'/robots.txt');
    }

    public function requestsLeft(): int
    {
        return config('collector.daily_cap') - $this->requestsToday($this->circuit->state(self::NAME));
    }

    private function requestsToday(SourceState $state): int
    {
        return $state->count_date?->toDateString() === now('Asia/Dhaka')->toDateString() ? $state->count_today : 0;
    }

    public function health(): array
    {
        $state = $this->circuit->state(self::NAME);
        $day = now()->subDay();
        $pages = RawPage::query()->where('source', self::NAME)->where('created_at', '>', $day)->count();
        $failures = ParseFailure::query()->where('source', self::NAME)->where('created_at', '>', $day)->count();

        return [
            'source' => self::NAME, 'circuit' => $state->circuit, 'reason' => $state->reason, 'changed_at' => $state->changed_at,
            'last_success_at' => $state->last_success_at, 'requests_today' => $this->requestsToday($state),
            'daily_cap' => config('collector.daily_cap'), 'pages_last_day' => $pages, 'pages_last_hour' => RawPage::query()->where('source', self::NAME)->where('created_at', '>', now()->subHour())->count(),
            'parse_failure_rate' => $pages === 0 ? 0.0 : round(100 * $failures / $pages, 1),
            'newest_tender_at' => Tender::query()->where('source', self::NAME)->max('created_at'),
            'robots' => $state->robots_rules === null ? 'none' : 'obeyed', 'last_run' => SourceRun::query()->where('source', self::NAME)->latest('id')->first(),
        ];
    }

    /**
     * @template T
     *
     * @param  Closure(string): T  $parser
     * @return T
     */
    private function parse(RawPage $raw, int $version, Closure $parser): mixed
    {
        try {
            return $parser((string) gzdecode((string) base64_decode($raw->body, true)));
        } catch (ParseFailed $failure) {
            ParseFailure::query()->create(['source' => $raw->source, 'kind' => $raw->kind, 'ref' => $raw->ref, 'reason' => mb_substr($failure->getMessage(), 0, 250), 'parser_version' => $version, 'raw_page_id' => $raw->id]);
            throw $failure;
        }
    }
}

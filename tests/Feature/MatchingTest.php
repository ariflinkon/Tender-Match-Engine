<?php

use App\Modules\Alerts\AlertCenter;
use App\Modules\Alerts\Models\AlertDelivery;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Companies\Models\LiquidityItem;
use App\Modules\Companies\Models\PastContract;
use App\Modules\Companies\Models\Turnover;
use App\Modules\Matching\MatchCompany;
use App\Modules\Matching\Matcher;
use App\Modules\Matching\Models\MatchResult;
use App\Modules\Matching\RuleBook;
use App\Modules\Tenders\Models\WorkTypePhrase;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(ReferenceSeeder::class);
    $this->user = companyOwner(['work_types' => ['roads'], 'districts' => ['dhaka'], 'best_year_value' => '200000000', 'has_ongoing_work' => false, 'founded_on' => '2010-01-01']);
    $this->company = currentCompanyOf($this->user);
    app(CurrentCompany::class)->run($this->company, function () {
        Turnover::query()->create(['financial_year' => '2024-2025', 'public_amount' => '300000000']);
        LiquidityItem::query()->create(['kind' => 'cash', 'amount' => '60000000']);
        PastContract::query()->create(['title' => 'Old road', 'work_types' => ['roads'], 'value' => '200000000', 'completed_on' => '2024-01-01']);
    });
});

it('stores a result with its rule version, hash and encrypted figures', function () {
    $tender = openTender();
    $match = app(Matcher::class)->matchTender($this->company, $tender);
    expect($match->verdict)->toBe('LIKELY')->and($match->rule_version)->toBe(app(RuleBook::class)->active()->id)->and($match->input_hash)->toHaveLength(64)
        ->and($match->checks)->toHaveCount(4)->and($match->checks->pluck('source')->unique()->all())->toBe(['plan_estimate'])
        ->and(DB::table('requirement_checks')->where('key', 'turnover')->value('have'))->not->toContain('300000000');
});

it('skips what has not changed and recalculates what has', function () {
    $tender = openTender();
    app(Matcher::class)->matchCompany($this->company);
    $first = MatchResult::query()->withoutGlobalScopes()->sole();
    $this->travel(1)->minutes();
    app(Matcher::class)->matchCompany($this->company);
    expect($first->fresh()->updated_at)->toEqual($first->updated_at);
    app(CurrentCompany::class)->run($this->company, fn () => LiquidityItem::query()->sole()->update(['amount' => '1000000']));
    app(Matcher::class)->matchCompany($this->company);
    expect(MatchResult::query()->withoutGlobalScopes()->sole()->verdict)->toBe('GAP_LIKELY');
    $tender->estimate->update(['amount' => null, 'confidence' => 'unit_uncertain']);
    app(Matcher::class)->matchCompany($this->company);
    expect(MatchResult::query()->withoutGlobalScopes()->sole()->verdict)->toBe('NEEDS_DOC');
});

it('alerts once about a strong new match', function () {
    openTender();
    app(MatchCompany::class, ['companyId' => $this->company->id])->handle(app(Matcher::class), app(AlertCenter::class));
    app(MatchCompany::class, ['companyId' => $this->company->id])->handle(app(Matcher::class), app(AlertCenter::class));
    expect(AlertDelivery::query()->count())->toBe(1)->and(AlertDelivery::query()->sole()->channel)->toBe('in_app');
});

it('lists, filters and shows tenders with the source of every figure', function () {
    $tender = openTender();
    openTender(['title' => 'Road in Khulna', 'district_code' => 'khulna']);
    app(Matcher::class)->matchCompany($this->company);
    $this->actingAs($this->user);
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->has('rows', 2)->where('rows.0.id', $tender->id));
    $this->get('/tenders?district=khulna')->assertInertia(fn ($page) => $page->has('rows.data', 1));
    $this->get('/tenders?scope=all&q=khulna&min=1%20crore&days=30&work_type=roads&sort=newest&verdict=LIKELY')->assertInertia(fn ($page) => $page->has('rows.data', 1));
    $this->get('/tenders?scope=all&min=100%20crore')->assertInertia(fn ($page) => $page->has('rows.data', 0));
    $this->get("/tenders/{$tender->id}")->assertInertia(fn ($page) => $page->where('match.verdict', 'LIKELY')->has('match.checks', 4)->has('match.checks.0.source')->has('match.factors.work_type.reason'));
});

it('never uses the word for "qualified" in a stage one label', function () {
    foreach (['bn', 'en'] as $locale) {
        expect(implode(' ', trans('verdicts', [], $locale)))->not->toContain('যোগ্য')->not->toContain('qualif');
    }
});

it('makes a new rule version for each edit and can go back', function () {
    $rules = app(RuleBook::class);
    $first = $rules->active();
    WorkTypePhrase::query()->create(['work_type_code' => 'roads', 'phrase' => 'link lane', 'negative' => false]);
    $second = $rules->publish($first->weights, 'added');
    expect($rules->classifier()->classify('Link lane at Ward 2'))->toHaveKey('roads');
    $rules->activate($first);
    expect($rules->classifier()->classify('Link lane at Ward 2'))->toBe([])->and($second->fresh()->active)->toBeFalse();
});

it('matches 1,000 tenders for one company well inside a job', function () {
    foreach (range(1, 1000) as $n) {
        openTender(['external_id' => "7$n"]);
    }
    $start = microtime(true);
    app(Matcher::class)->matchCompany($this->company);
    expect(microtime(true) - $start)->toBeLessThan(20)->and(MatchResult::query()->withoutGlobalScopes()->count())->toBe(1000);
});

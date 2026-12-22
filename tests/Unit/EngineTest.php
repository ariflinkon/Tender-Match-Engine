<?php

use App\Modules\Estimates\PackageMatcher;
use App\Modules\Estimates\UnitResolver;
use App\Modules\Matching\Engine\Capability;
use App\Modules\Matching\Engine\Formulas;
use App\Modules\Matching\Engine\Guidance;
use App\Modules\Matching\Engine\JointVenture;
use App\Modules\Matching\Engine\Relevance;
use App\Modules\Matching\Engine\StageOne;
use App\Modules\Matching\Engine\StageTwo;
use App\Modules\Matching\Engine\TenderFacts;
use App\Modules\Matching\Engine\WorkTypeClassifier;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

function taka(string $text): BigDecimal
{
    return Money::parse($text) ?? throw new InvalidArgumentException($text);
}

function tender(array $changes = []): TenderFacts
{
    return new TenderFacts(...[
        'title' => 'Road work', 'method' => 'OTM', 'closesAt' => CarbonImmutable::parse('2027-01-06'), 'workTypes' => ['roads'],
        'estimate' => taka('24 crore'), 'estimateConfidence' => 'exact', 'durationMonths' => 18, 'district' => 'dhaka', ...$changes,
    ]);
}

function company(array $changes = []): Capability
{
    return new Capability(...[
        'experienceYears' => 10,
        'contracts' => [['value' => taka('20 crore'), 'work_types' => ['roads'], 'public' => true, 'prime' => true, 'completed' => '2025-01-01', 'title' => 'x']],
        'averageTurnover' => taka('30 crore'), 'liquidAssets' => taka('6 crore'), 'bestYear' => taka('20 crore'), 'commitments' => [], ...$changes,
    ]);
}

const NOW = '2026-12-22';

function stageOne(TenderFacts $tender, Capability $company): array
{
    return StageOne::evaluate($tender, $company, Guidance::defaults(), CarbonImmutable::parse(NOW));
}

function stageTwo(array $requirements, ?Capability $company = null, bool $jv = true, array $answers = [], array $tender = []): array
{
    return StageTwo::evaluate(tender($tender), $company ?? company(), $requirements, $answers, $jv, CarbonImmutable::parse(NOW));
}

function need(string $key, string $value, bool $confirmed = true): array
{
    return ['key' => $key, 'value' => $value, 'confirmed' => $confirmed];
}

// Appendix A of the build prompt, by case number.

it('A1 works out liquid assets', fn () => expect((string) Formulas::liquidAssets(taka('24 crore'), 18, '3'))->toBe('40000000.00'));

it('A2 works out turnover', fn () => expect((string) Formulas::turnover(taka('24 crore'), 18, '1.5'))->toBe('240000000.00'));

it('A3 works out tender capacity', fn () => expect((string) Formulas::tenderCapacity(taka('10 crore'), 18, taka('5 crore')))->toBe('137500000.00'));

it('A4 shows the capacity shortfall', function () {
    $company = company(['bestYear' => taka('10 crore'), 'commitments' => [['remaining' => taka('5 crore'), 'months_left' => 6]]]);
    $check = collect(stageOne(tender(), $company)['checks'])->firstWhere('key', 'capacity');
    expect($check['min'])->toBe('168000000.00')->and($check['short'])->toBe('30500000.00')->and($check['status'])->toBe('below');
});

it('A5 counts under 12 months as one year', fn () => expect((string) Formulas::years(10))->toBe('1'));

it('A6 reads lakh and taka plan costs as the same value', function () {
    $security = taka('1 crore');
    expect((string) UnitResolver::resolve(BigDecimal::of('5558.37'), $security))->toBe('555837000.00')
        ->and((string) UnitResolver::resolve(BigDecimal::of('555837000.00'), $security))->toBe('555837000.00');
});

it('A7 finds a lower bound from the security', fn () => expect(Money::group(Formulas::estimateLowerBound(taka('400000'))))->toBe('1,33,33,333'));

it('A9 reads Bangla amounts', fn (string $text, ?string $expected) => expect(Money::parse($text)?->toScale(0)->__toString())->toBe($expected))->with([
    ['২ কোটি ৫০ লক্ষ', '25000000'], ['2.5 কোটি', '25000000'], ['২৫০ লাখ', '25000000'], ['25000000', '25000000'], ['Tk. 2,50,00,000/-', '25000000'],
    ['৳ ৫০ হাজার', '50000'], ['1.5 crore', '15000000'], ['abc', null], ['', null], ['5 apples', null], ['2..5 crore', null],
]);

it('A11 fails a lead partner under the minimum share', function () {
    $result = JointVenture::check(taka('20 crore'), [taka('7 crore'), taka('14 crore')], '40', '25');
    expect($result['total_ok'])->toBeTrue()->and($result['partners'][0])->toMatchArray(['need' => '80000000.00', 'ok' => false])
        ->and($result['partners'][1]['ok'])->toBeTrue()->and($result['ok'])->toBeFalse();
});

it('A12 asks about enlistment, then blocks without it', function () {
    expect(stageOne(tender(['method' => 'LTM']), company())['code'])->toBe('NEEDS_DOC')
        ->and(stageOne(tender(['method' => 'LTM']), company(['enlistments' => []]))['code'])->toBe('BLOCKED');
});

it('A13 refuses a joint venture for limited tenders', fn () => expect(JointVenture::refusal(Guidance::defaults()['e-PW2B']['jv'], taka('4 crore')))->toBe('not_permitted'));

it('A14 never passes with an unconfirmed requirement', function () {
    expect(stageTwo([need('turnover', '200000000'), need('liquid_assets', '40000000', false)])['code'])->toBe('REVIEW')
        ->and(stageTwo([need('turnover', '200000000'), need('liquid_assets', '40000000')])['code'])->toBe('MEETS');
});

// Rules beyond the appendix.

it('refuses a joint venture for a small e-PW2A tender', function () {
    $jv = Guidance::defaults()['e-PW2A']['jv'];
    expect(JointVenture::refusal($jv, taka('2.9 crore')))->toBe('below_minimum_estimate')->and(JointVenture::refusal($jv, taka('3 crore')))->toBeNull();
});

it('finds business share problems', function () {
    expect(JointVenture::shareProblems(['60', '40'], '40', '25'))->toBe([])
        ->and(JointVenture::shareProblems(['45', '55'], '40', '25'))->toBe(['lead_not_highest'])
        ->and(JointVenture::shareProblems(['70', '20'], '40', '25'))->toBe(['total', 'partner_minimum']);
});

it('is likely only when every range is cleared', function () {
    expect(stageOne(tender(), company())['code'])->toBe('LIKELY')
        ->and(stageOne(tender(), company(['liquidAssets' => null]))['code'])->toBe('NEEDS_DOC')
        ->and(stageOne(tender(), company(['averageTurnover' => taka('20 crore')]))['code'])->toBe('NEEDS_DOC')
        ->and(stageOne(tender(), company(['averageTurnover' => taka('10 crore')]))['code'])->toBe('GAP_LIKELY');
});

it('never says likely from a lower bound', fn () => expect(stageOne(tender(['estimateConfidence' => 'security_bound']), company())['code'])->toBe('NEEDS_DOC'));

it('uses no figure whose unit is uncertain', fn () => expect(stageOne(tender(['estimateConfidence' => 'unit_uncertain']), company())['checks'])->toBe([]));

it('blocks a closed tender', fn () => expect(stageOne(tender(['closesAt' => CarbonImmutable::parse('2026-12-01')]), company())['code'])->toBe('BLOCKED'));

it('picks the document type', function () {
    expect(tender()->documentType())->toBe('e-PW3')->and(tender(['estimate' => taka('5 crore')])->documentType())->toBe('e-PW2A')
        ->and(tender(['method' => 'OSTETM'])->documentType())->toBe('e-PW3A')->and(tender(['estimate' => null, 'estimateConfidence' => 'unknown'])->documentType())->toBeNull();
});

it('offers a fix only where one is allowed', function () {
    $poor = company(['averageTurnover' => taka('1 crore')]);
    expect(stageTwo([need('turnover', '200000000')], $poor)['code'])->toBe('FIXABLE')
        ->and(stageTwo([need('turnover', '200000000')], $poor, jv: false)['code'])->toBe('FAILS')
        ->and(stageTwo([need('experience_years', '15')])['code'])->toBe('FAILS')
        ->and(stageTwo([need('turnover', '200000000')], $poor, tender: ['closesAt' => CarbonImmutable::parse('2026-12-24')])['code'])->toBe('FAILS')
        ->and(stageTwo([need('personnel', '1 engineer')], answers: ['personnel' => false])['checks'][0]['fix'])->toBe('hire');
});

it('reviews when nothing was confirmed', fn () => expect(stageTwo([])['code'])->toBe('REVIEW'));

it('spreads a running contract over its remaining time', function () {
    expect((string) Formulas::commitmentWithin(taka('24 lakh'), 24, 12))->toBe('1200000.00')
        ->and((string) Formulas::commitmentWithin(taka('24 lakh'), 6, 10))->toBe('2400000');
});

it('matches packages by normalised number, then by description', function () {
    $packages = [
        ['package_no' => 'Z4_WD-16 / SP', 'description' => 'Road at Ward 32', 'cost' => '1', 'method' => 'OTM'],
        ['package_no' => 'Z4-WD-17-SP', 'description' => 'Construction of drain along the main road in ward 33', 'cost' => '2', 'method' => 'OTM'],
    ];
    expect(PackageMatcher::find('Z4-WD_16-SP', '', $packages)['confidence'])->toBe('exact')
        ->and(PackageMatcher::find('OTHER', 'Construction of drain along the main road in ward 33.', $packages))->toMatchArray(['confidence' => 'probable'])
        ->and(PackageMatcher::find('OTHER', 'Something else entirely', $packages))->toBeNull();
});

it('leaves an impossible unit unresolved', function () {
    expect(UnitResolver::resolve(BigDecimal::of('5000000'), taka('10 crore')))->toBeNull()
        ->and((string) UnitResolver::resolve(BigDecimal::of('17608066.00'), taka('400000')))->toBe('17608066.00');
});

it('classifies by phrase with longer phrases first', function () {
    $classifier = new WorkTypeClassifier([
        ['phrase' => 'road', 'type' => 'roads', 'negative' => false], ['phrase' => 'road roller', 'type' => 'roads', 'negative' => true],
        ['phrase' => 'box culvert', 'type' => 'bridges', 'negative' => false], ['phrase' => 'সড়ক', 'type' => 'roads', 'negative' => false],
        ['phrase' => 'drain', 'type' => 'drains', 'negative' => false],
    ]);
    expect(array_keys($classifier->classify('Work on roads and drains')))->toEqualCanonicalizing(['roads', 'drains'])
        ->and($classifier->classify('Purchase of road roller'))->toBe([])
        ->and($classifier->classify('সড়কের উন্নয়ন'))->toHaveKey('roads')
        ->and($classifier->classify('Broadcast equipment'))->toBe([]);
});

it('scores relevance apart from eligibility', function () {
    $company = company(['workTypes' => ['roads'], 'districts' => ['dhaka'], 'minValue' => taka('1 crore'), 'maxValue' => taka('50 crore'), 'methods' => ['OTM']]);
    $now = CarbonImmutable::parse(NOW);
    expect(Relevance::score(tender(), $company, Relevance::WEIGHTS, $now)['score'])->toBe(100)
        ->and(Relevance::score(tender(['workTypes' => []]), $company, Relevance::WEIGHTS, $now, ['roads'])['factors']['work_type']['points'])->toBe(5);
});

it('formats amounts the South Asian way', function () {
    expect(Money::group('133333333'))->toBe('13,33,33,333')->and(Money::group(999))->toBe('999')->and(Money::group('-1000'))->toBe('-1,000')
        ->and(Money::compact('13333333'))->toBe('1.33 কোটি')->and(Money::compact('250000', 'en'))->toBe('2.5 lakh');
});

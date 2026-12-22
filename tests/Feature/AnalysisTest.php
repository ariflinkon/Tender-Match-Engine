<?php

use App\Modules\Companies\CurrentCompany;
use App\Modules\Companies\Models\JvPartner;
use App\Modules\Companies\Models\LiquidityItem;
use App\Modules\Companies\Models\PastContract;
use App\Modules\Companies\Models\Turnover;
use App\Modules\Documents\Models\DocumentAnalysis;
use App\Modules\Documents\StdDefinitions;
use App\Modules\Documents\TdsParser;
use Database\Seeders\ReferenceSeeder;

// Invented sample text in the shape of a data sheet. Real documents are still to come from the owner.
const TDS = [
    ['page' => 41, 'text' => 'Section 2. Tender Data Sheet e-PW3 ITT 13.1(a) The minimum number of years of general experience of the Tenderer in the construction works as Prime Contractor shall be 5 (five) years.
        ITT 13.1(b) The minimum specific experience in at least 1 (one) contract of similar nature, each with a value of at least Tk 12,00,00,000 within the last 5 years.'],
    ['page' => 42, 'text' => 'ITT 14.1 (b) The required average annual construction turnover shall be greater than Tk. ২০ কোটি over the last 5 years. ITT 14.1(c) The minimum amount of liquid assets shall be Tk 4.00 crore.
        ITT 14.1(d) The minimum Tender Capacity shall be: Tk 168000000. ITT 15.1 Project Manager, 1, 10 years, 5 years ITT 16.1 Road roller 2 nos ITT 17.2 JV'],
];

beforeEach(function () {
    $this->seed(ReferenceSeeder::class);
    $this->user = companyOwner(['founded_on' => '2010-01-01', 'best_year_value' => '200000000', 'has_ongoing_work' => false]);
    app(CurrentCompany::class)->run(currentCompanyOf($this->user), function () {
        Turnover::query()->create(['financial_year' => '2024-2025', 'public_amount' => '70000000']);
        LiquidityItem::query()->create(['kind' => 'cash', 'amount' => '60000000']);
        PastContract::query()->create(['title' => 'Old road', 'work_types' => ['roads'], 'value' => '200000000', 'completed_on' => '2024-01-01']);
        $this->partner = JvPartner::query()->create(['name' => 'Partner', 'average_turnover' => '140000000', 'liquid_assets' => '90000000', 'best_year_value' => '200000000'])->id;
    });
    $this->tender = openTender();
    $this->actingAs($this->user);
});

function confirmAll(DocumentAnalysis $analysis, array $changes = []): array
{
    $values = [];
    foreach ($analysis->requirements()->get() as $row) {
        $values[$row->id] = ($changes[$row->key] ?? []) + ['value' => $row->value, 'confirmed' => true, 'not_stated' => $row->value === null];
    }

    return ['values' => $values, 'table' => ['personnel' => true, 'equipment' => true, 'documents' => true], 'jv' => ['allowed' => true, 'lead' => 40, 'other' => 25]];
}

function analysis(): DocumentAnalysis
{
    test()->post('/tenders/'.test()->tender->id.'/analysis', ['method' => 'text', 'pages' => TDS])->assertRedirect();

    return DocumentAnalysis::query()->withoutGlobalScopes()->latest('id')->first();
}

it('tells the document types apart', function () {
    $types = array_keys(StdDefinitions::fields());
    expect(TdsParser::detect('Standard document e-PW3A and e-PW3A, see e-PW3', $types))->toBe('e-PW3A')->and(TdsParser::detect('e - PW2B', $types))->toBe('e-PW2B')->and(TdsParser::detect('nothing', $types))->toBeNull();
});

it('reads values with their page and excerpt', function () {
    $rows = collect(TdsParser::parse(TDS, StdDefinitions::fields()['e-PW3']))->keyBy('key');
    expect($rows['experience_years']['value'])->toBe('5')->and($rows['similar_count']['value'])->toBe('1')
        ->and((float) $rows['similar_contract']['value'])->toBe(120000000.0)->and((float) $rows['turnover']['value'])->toBe(200000000.0)
        ->and((float) $rows['liquid_assets']['value'])->toBe(40000000.0)->and((float) $rows['capacity']['value'])->toBe(168000000.0)
        ->and($rows['similar_contract']['page'])->toBe(41)->and($rows['turnover']['page'])->toBe(42)->and($rows['turnover']['excerpt'])->toContain('average annual')
        ->and($rows['documents']['value'])->toBeNull();
});

it('suggests, then waits for the user before any result', function () {
    $analysis = analysis();
    expect($analysis->verdict)->toBeNull()->and($analysis->document_type)->toBe('e-PW3')->and($analysis->requirements()->where('confirmed', true)->count())->toBe(0);
    $input = confirmAll($analysis, ['turnover' => ['confirmed' => false]]);
    $this->put("/analyses/{$analysis->id}", $input)->assertSessionHasNoErrors();
    expect($analysis->fresh()->verdict)->toBe('REVIEW');
});

it('finds a fixable gap, and none once it is covered', function () {
    $analysis = analysis();
    $this->put("/analyses/{$analysis->id}", confirmAll($analysis));
    $check = collect($analysis->fresh()->result['checks'])->firstWhere('key', 'turnover');
    expect($analysis->fresh()->verdict)->toBe('FIXABLE')->and($check['fix'])->toBe('joint_venture')->and((float) $check['short'])->toBe(130000000.0);
    $this->put("/analyses/{$analysis->id}", confirmAll($analysis, ['turnover' => ['value' => '৭ কোটি']]));
    expect($analysis->fresh()->verdict)->toBe('MEETS');
    $this->get("/analyses/{$analysis->id}/report")->assertOk();
});

it('simulates a joint venture with the document shares', function () {
    $analysis = analysis();
    $this->put("/analyses/{$analysis->id}", confirmAll($analysis));
    $result = $this->postJson("/analyses/{$analysis->id}/joint-venture", ['partners' => [$this->partner], 'shares' => [60, 40]])->assertOk()->json();
    $turnover = collect($result['checks'])->firstWhere('key', 'turnover');
    expect($turnover['total_ok'])->toBeTrue()->and($turnover['partners'][0]['ok'])->toBeFalse()->and($turnover['partners'][1]['ok'])->toBeTrue()->and($result['problems'])->toBe([]);
});

it('A13 refuses the simulator for a limited tender', function () {
    $tender = openTender(['method' => 'LTM']);
    $this->post("/tenders/{$tender->id}/analysis", ['method' => 'manual', 'document_type' => 'e-PW2B']);
    $analysis = DocumentAnalysis::query()->withoutGlobalScopes()->latest('id')->first();
    $this->postJson("/analyses/{$analysis->id}/joint-venture", ['partners' => [$this->partner], 'shares' => [60, 40]])->assertOk()->assertJson(['refusal' => 'not_permitted']);
});

it('opens a manual form when nothing could be read', function () {
    $this->post("/tenders/{$this->tender->id}/analysis", ['method' => 'manual'])->assertRedirect();
    $analysis = DocumentAnalysis::query()->withoutGlobalScopes()->latest('id')->first();
    expect($analysis->document_type)->toBe('e-PW3')->and($analysis->requirements()->count())->toBe(9);
});

it('asks for a value or "not stated"', function () {
    $analysis = analysis();
    $row = $analysis->requirements()->where('key', 'turnover')->first();
    $this->put("/analyses/{$analysis->id}", confirmAll($analysis, ['turnover' => ['value' => '', 'not_stated' => false]]))->assertSessionHasErrors("values.{$row->id}.value");
});

<?php

use App\Models\User;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Companies\Models\Company;
use App\Modules\Estimates\Models\TenderEstimate;
use App\Modules\Tenders\Models\Tender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Unit');

/** A saved page. The portal pages in tests/Fixtures are shortened and hold no official's details. */
function savedPage(string $name): string
{
    return file_get_contents(__DIR__.'/Fixtures/'.$name);
}

/** An owner with a company on the 7-day trial of the Pro plan. */
function companyOwner(array $profile = [], string $role = 'owner'): User
{
    $user = User::factory()->create(['geckox_id' => fake()->unique()->numberBetween(1, 999999), 'phone' => '017'.fake()->unique()->numerify('########')]);
    $company = Company::query()->create(['name' => fake()->company()]);
    $company->users()->attach($user, ['role' => $role]);
    $company->profile()->create($profile);
    $user->update(['current_company_id' => $company->id]);
    Subscription::query()->create(['company_id' => $company->id, 'plan_id' => Plan::query()->where('code', 'pro')->value('id'), 'is_trial' => true, 'starts_at' => now(), 'ends_at' => now()->addDays(7)]);

    return $user;
}

function currentCompanyOf(User $user): Company
{
    return Company::query()->findOrFail($user->current_company_id);
}

/** @param array<string, mixed> $changes */
function openTender(array $changes = [], ?string $estimate = '240000000'): Tender
{
    $tender = Tender::query()->create($changes + [
        'source' => 'egp', 'external_id' => (string) fake()->unique()->numberBetween(1000000, 9999999), 'nature' => 'Works', 'status' => 'Live', 'title' => 'Improvement of BC road at Sample Ward', 'method' => 'OTM', 'office' => 'LGED, Sample',
        'closes_at' => now()->addDays(20), 'published_at' => now(), 'district_code' => 'dhaka', 'duration_months' => 18, 'security_amount' => '5000000', 'detail_fetched_at' => now(), 'content_hash' => fake()->sha256(),
    ]);
    $tender->workTypes()->create(['work_type_code' => 'roads', 'phrase' => 'road']);
    TenderEstimate::query()->create(['tender_id' => $tender->id, 'amount' => $estimate, 'confidence' => $estimate === null ? 'unknown' : 'exact']);

    return $tender;
}

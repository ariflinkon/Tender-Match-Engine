<?php

use App\Models\User;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyDocument;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Companies\Models\PastContract;
use App\Modules\Companies\Models\Turnover;
use App\Modules\Documents\Models\DocumentAnalysis;
use App\Modules\Documents\Models\StdTemplate;
use App\Modules\Pipeline\Models\SavedFilter;
use App\Modules\Pipeline\Models\TrackedTender;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->seed(ReferenceSeeder::class);
    config(['tender.site.secret' => 'shared-secret']);
});

/** What geckox.net sends about a customer who is setting up. @return array<string, mixed> */
function setupCall(?array $access = [], array $answers = []): array
{
    $answer = siteAnswer(['email_verified' => true], $access);

    return ['user' => $answer['user'], 'access' => $answer['access'], 'locale' => 'en'] + ($answers === [] ? [] : ['answers' => $answers]);
}

it('is set up on geckox.net with three answers and shows matches at once', function () {
    openTender();
    $trial = ['trial' => true, 'ends_at' => time() + 7 * 86400];
    fromSite('/site/setup', setupCall($trial))->assertOk()->assertJsonPath('ready', false)->assertJsonPath('fields.0.name', 'work_types')->assertJsonPath('fields.1.label', 'Which districts do you want to work in?')->assertJsonCount(64, 'fields.1.options');
    $user = User::query()->where('geckox_id', 12)->sole();
    $this->actingAs($user)->get('/pipeline')->assertRedirect(route('companies.create'));
    $this->get('/companies/new')->assertRedirect('https://geckox.net/tools/geckox-tender/start');
    $this->post('/companies', ['name' => 'x', 'work_types' => ['roads'], 'districts' => ['dhaka']])->assertRedirect(route('companies.create'));

    $answers = ['company' => 'মেসার্স নমুনা', 'work_types' => ['roads'], 'districts' => ['dhaka']];
    fromSite('/site/setup/save', setupCall($trial, ['districts' => ['nowhere']] + $answers))->assertUnprocessable();
    fromSite('/site/setup/save', setupCall($trial, ['company' => 'x']))->assertUnprocessable()->assertJsonPath('errors', fn (array $errors): bool => array_keys($errors) === ['answers.work_types', 'answers.districts']);
    fromSite('/site/setup/save', setupCall($trial, $answers))->assertOk()->assertExactJson(['ok' => true]);
    fromSite('/site/setup/save', setupCall($trial, $answers))->assertOk();
    expect(Company::query()->sole()->name)->toBe('মেসার্স নমুনা');
    $subscription = Subscription::query()->sole();
    expect($subscription->is_trial)->toBeTrue()->and((int) round(now()->diffInDays($subscription->ends_at)))->toBe(7)->and(DB::table('match_results')->count())->toBe(1);
    fromSite('/site/setup', setupCall($trial))->assertExactJson(['ready' => true]);
    // Back to the page that was asked for before the setup.
    $this->get('/login?as=12')->assertRedirect(route('pipeline.index'));
    $this->get('/dashboard')->assertOk();
    $this->get('/companies/new')->assertInertia(fn ($page) => $page->component('companies/create')->has('workTypes')->has('districts'));
    $this->post('/companies', ['name' => 'Second', 'work_types' => ['roads'], 'districts' => ['dhaka']])->assertSessionHasErrors('name');
});

it('sets nothing up for a stranger, without a plan or for a suspended person', function () {
    $answers = ['company' => 'x', 'work_types' => ['roads'], 'districts' => ['dhaka']];
    fromSite('/site/setup', setupCall(), 'wrong')->assertUnauthorized();
    fromSite('/site/setup/save', setupCall([], $answers), 'wrong')->assertUnauthorized();
    expect(User::query()->count())->toBe(0);
    fromSite('/site/setup/save', setupCall(null, $answers))->assertForbidden();
    User::query()->sole()->forceFill(['suspended_at' => now()])->save();
    fromSite('/site/setup', setupCall())->assertExactJson(['ready' => true]);
    fromSite('/site/setup/save', setupCall([], $answers))->assertForbidden();
    expect(Company::query()->count())->toBe(0);
});

it('opens the company of the team for a member, who may still start one with a plan', function () {
    fromSite('/site/setup', setupCall(null))->assertJsonPath('ready', false);
    currentCompanyOf(companyOwner())->users()->attach(User::query()->where('geckox_id', 12)->sole(), ['role' => 'member']);
    fromSite('/site/setup', setupCall(null))->assertExactJson(['ready' => true]);
    fromSite('/site/setup', setupCall())->assertJsonPath('ready', false)->assertJsonPath('member', true);
});

it('signs in again when geckox.net names somebody else', function () {
    $user = companyOwner();
    $this->actingAs($user)->get("/login?as={$user->geckox_id}")->assertRedirect(route('dashboard'));
    $this->get('/login?as=9999999')->assertRedirectContains('https://geckox.net/tools/geckox-tender/open?state=');
    $this->assertGuest();
});

it('invites a teammate, who joins with that role', function () {
    $owner = companyOwner();
    $this->actingAs($owner)->post('/team/invitations', ['email' => 'mate@example.com', 'role' => 'member'])->assertSessionHas('invite_link');
    $link = session('invite_link');
    $this->actingAs(User::factory()->create())->post($link)->assertForbidden();
    $this->actingAs($mate = User::factory()->create(['email' => 'mate@example.com']))->post($link)->assertRedirect(route('dashboard'));
    expect($mate->companies()->sole()->pivot->role)->toBe('member')->and(Invitation::query()->withoutGlobalScopes()->count())->toBe(0);
    $this->get('/profile')->assertForbidden();
    $this->get('/plan')->assertForbidden();
    $this->get('/team')->assertForbidden();
});

it('keeps to the user limit of the plan', function () {
    $this->actingAs(companyOwner());
    foreach (['a@example.com', 'b@example.com'] as $email) {
        $this->post('/team/invitations', ['email' => $email, 'role' => 'member'])->assertSessionHasNoErrors();
    }
    $this->post('/team/invitations', ['email' => 'c@example.com', 'role' => 'member'])->assertSessionHasErrors('email');
});

it('saves profile parts and reads money in words', function () {
    $user = companyOwner();
    $this->actingAs($user)->post('/profile/turnovers', ['financial_year' => '2024-2025', 'public_amount' => '২ কোটি ৫০ লক্ষ'])->assertSessionHasNoErrors();
    $this->post('/profile/turnovers', ['financial_year' => '2024-2025', 'public_amount' => '3 crore'])->assertSessionHasNoErrors();
    $this->post('/profile/turnovers', ['financial_year' => '2023-2024', 'public_amount' => 'many'])->assertSessionHasErrors('public_amount');
    $raw = DB::table('turnovers')->sole()->public_amount;
    expect($raw)->not->toContain('30000000')->and(decrypt($raw, false))->toBe('30000000');
    $this->patch('/profile', ['best_year_value' => '10 crore', 'tin' => '123456789012', 'founded_on' => '2010-01-01', 'business_type' => 'limited'])->assertSessionHasNoErrors();
    $row = DB::table('company_profiles')->where('company_id', $user->current_company_id)->sole();
    expect($row->tin)->not->toContain('123456789012')->and($row->best_year_value)->not->toContain('100000000');
    $this->get('/profile')->assertInertia(fn ($page) => $page->component('profile')->where('completeness.sections.identity', true)->where('completeness.sections.best_year', true));
});

it('keeps vault files private and behind short links', function () {
    Storage::fake('local');
    $this->actingAs(companyOwner())->post('/documents', ['type' => 'trade_licence', 'expires_on' => '2027-06-30', 'file' => UploadedFile::fake()->create('licence.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors();
    $this->post('/documents', ['type' => 'other', 'file' => UploadedFile::fake()->create('run.php', 5, 'text/x-php')])->assertSessionHasErrors('file');
    $link = $this->get('/documents')->viewData('page')['props']['documents'][0]['link'];
    $id = CompanyDocument::query()->withoutGlobalScopes()->sole()->id;
    $this->get($link)->assertOk();
    $this->get("/documents/$id/file")->assertForbidden();
    $this->actingAs(companyOwner())->get($link)->assertNotFound();
});

it('goes read-only after the grace days, and keeps the data', function () {
    $user = companyOwner();
    Subscription::query()->update(['is_trial' => false]);
    $this->actingAs($user)->travel(9)->days();
    $this->post('/profile/equipment', ['type' => 'Mixer', 'quantity' => 1, 'ownership' => 'owned'])->assertSessionMissing('error');
    $this->travel(2)->days();
    $this->post('/profile/equipment', ['type' => 'Roller', 'quantity' => 1, 'ownership' => 'owned'])->assertSessionHas('error');
    expect(DB::table('equipment')->count())->toBe(1);
    $this->get('/profile')->assertOk();
    $this->get('/plan')->assertOk();
    $this->get('/settings/export')->assertOk()->assertSee('Mixer');
    $this->get('/tenders/'.openTender()->id)->assertInertia(fn ($page) => $page->component('tenders/locked')->missing('tender.security_amount'));
});

it('ends a trial without extra days', function () {
    $this->actingAs(companyOwner())->travel(8)->days();
    $this->post('/profile/equipment', ['type' => 'Mixer', 'quantity' => 1, 'ownership' => 'owned'])->assertSessionHas('error');
});

it('has no customer route that reaches another company', function () {
    $other = companyOwner();
    $tender = openTender();
    $ids = app(CurrentCompany::class)->run(currentCompanyOf($other), function () use ($other, $tender): array {
        $tracked = TrackedTender::query()->create(['tender_id' => $tender->id]);
        $analysis = DocumentAnalysis::query()->create(['tender_id' => $tender->id, 'user_id' => $other->id, 'document_type' => 'e-PW3', 'answers' => ['jv' => ['allowed' => true, 'lead' => '40', 'other' => '25']]]);

        return [
            'item' => PastContract::query()->create(['title' => 'x', 'value' => 1, 'completed_on' => '2025-01-01'])->id,
            'document' => CompanyDocument::query()->create(['type' => 'other'])->id,
            'analysis' => $analysis->id, 'pipeline' => $tracked->id, 'task' => $tracked->checklist()->create(['label' => 'x'])->id,
            'filter' => SavedFilter::query()->create(['user_id' => $other->id, 'name' => 'x', 'filters' => []])->id,
            'invitation' => Invitation::query()->create(['email' => 'x@example.com', 'token_hash' => 'x', 'expires_at' => now()->addDay()])->id,
            'company' => $other->current_company_id, 'user' => $other->id,
        ];
    });
    $this->actingAs(companyOwner());
    $checked = 0;
    foreach (Route::getRoutes() as $route) {
        $names = array_diff($route->parameterNames(), ['section', 'tender']);
        if ($names === [] || ! in_array('auth', $route->middleware(), true) || str_starts_with((string) $route->getName(), 'invitations.')) {
            continue;
        }
        $params = [];
        foreach ($route->parameterNames() as $name) {
            $params[$name] = match (true) {
                $name === 'section' => 'contracts',
                $name === 'item' && str_starts_with($route->getName(), 'pipeline') => $ids['pipeline'],
                default => $ids[$name],
            };
        }
        // Valid input, so that only the company check can refuse.
        $input = ['title' => 'x', 'is_public' => true, 'value' => '1', 'role' => 'prime', 'completed_on' => '2025-01-01', 'has_certificate' => false, 'body' => 'x', 'label' => 'x', 'stage' => 'new',
            'values' => [1 => ['value' => '1', 'confirmed' => true, 'not_stated' => false]], 'jv' => ['allowed' => true, 'lead' => 40, 'other' => 25], 'partners' => [1], 'shares' => [60, 40]];
        $input = str_starts_with($route->getName(), 'team.role') ? ['role' => 'member'] : $input;
        $method = $route->methods()[0];
        $url = $route->getName() === 'documents.file' ? URL::temporarySignedRoute('documents.file', now()->addMinute(), $params) : route($route->getName(), $params);
        expect($this->call($method, $url, $input)->getStatusCode())->toBe(404, "$method {$route->uri()} did not refuse");
        $checked++;
    }
    expect($checked)->toBeGreaterThan(18);
});

it('returns nothing from customer tables without a company', function () {
    $user = companyOwner();
    app(CurrentCompany::class)->run(currentCompanyOf($user), fn () => Turnover::query()->create(['financial_year' => '2024-2025', 'public_amount' => '1']));
    app(CurrentCompany::class)->set(null);
    expect(Turnover::query()->count())->toBe(0);
});

it('deletes an account and what the company entered', function () {
    $user = companyOwner(['tin' => '1']);
    $this->actingAs($user)->delete('/settings/account', ['confirm' => 'other@example.com'])->assertSessionHasErrors('confirm');
    $this->delete('/settings/account', ['confirm' => $user->email])->assertRedirect('https://geckox.net/account');
    expect(DB::table('company_profiles')->count())->toBe(0)->and($user->fresh()->email)->toStartWith('deleted-')->and($user->fresh()->geckox_id)->toBeNull();
    $this->assertGuest();
});

it('seeds every template with fields', fn () => expect(StdTemplate::query()->with('versions')->get()->every(fn ($template) => $template->versions[0]->definition['fields'] !== []))->toBeTrue());

it('opens a project in Construction Management from a won tender, with what the notice says and no price', function () {
    config(['tender.sitelog_url' => 'https://geckox.net/construction-management']);
    $this->actingAs($user = companyOwner());
    $tender = openTender(['title' => 'Construction of a school & boundary wall', 'office' => 'LGED, Bogura']);
    $item = app(CurrentCompany::class)->run(currentCompanyOf($user), fn () => TrackedTender::query()->create(['tender_id' => $tender->id]));
    $this->get("/pipeline/{$item->id}")->assertInertia(fn ($page) => $page->where('project_url', null));
    $this->patch("/pipeline/{$item->id}", ['stage' => 'result', 'outcome' => 'won'])->assertSessionHasNoErrors();
    $this->get("/pipeline/{$item->id}")->assertInertia(fn ($page) => $page->where('project_url', function (string $url) use ($tender): bool {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return str_starts_with($url, 'https://geckox.net/construction-management/projects?new=1&') && ! isset($query['amount'])
            && [$query['name_bn'], $query['client'], $query['tender']] === [$tender->title, 'LGED, Bogura', $tender->external_id];
    }));
});

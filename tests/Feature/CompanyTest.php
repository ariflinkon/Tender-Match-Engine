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

beforeEach(fn () => $this->seed(ReferenceSeeder::class));

it('takes a new user from sign up to a company on trial', function () {
    $this->post('/register', ['name' => 'Test User', 'email' => 'user@example.com', 'phone' => '01712345678', 'password' => 'long-password-1', 'password_confirmation' => 'long-password-1'])->assertRedirect('/dashboard');
    $user = User::query()->sole();
    $this->get('/dashboard')->assertRedirect(route('verification.notice'));
    $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]))->assertRedirect();
    $this->get('/dashboard')->assertRedirect(route('companies.create'));
    $this->post('/companies', ['name' => 'মেসার্স নমুনা', 'phone' => '০১৭১২৩৪৫৬৭৮', 'bin' => '000123456-0101'])->assertRedirect(route('profile.show'));
    $subscription = Subscription::query()->sole();
    expect($subscription->is_trial)->toBeTrue()->and((int) round(now()->diffInDays($subscription->ends_at)))->toBe(14)->and($user->fresh()->phone)->toBe('01712345678');
    $this->get('/dashboard')->assertOk();
});

it('gives one trial per company', function (array $second) {
    $first = User::factory()->create();
    $this->actingAs($first)->post('/companies', ['name' => 'A', 'phone' => '01712345678', 'bin' => '000123456-0101']);
    $this->actingAs(User::factory()->create())->post('/companies', ['name' => 'B', ...$second]);
    expect(Subscription::query()->count())->toBe(1);
})->with([[['phone' => '+8801712345678']], [['phone' => '01812345678', 'bin' => '000 123 456 0101']]]);

it('ends a trial when a used BIN is added later', function () {
    $this->actingAs(User::factory()->create())->post('/companies', ['name' => 'A', 'phone' => '01712345678', 'bin' => '000123456-0101']);
    $second = User::factory()->create();
    $this->actingAs($second)->post('/companies', ['name' => 'B', 'phone' => '01812345678']);
    $this->patch('/profile', ['bin' => '0001234560101']);
    expect(Company::query()->where('name', 'B')->sole()->subscription->ends_at->isFuture())->toBeFalse();
});

it('invites a teammate, who joins with that role', function () {
    $owner = companyOwner();
    $this->actingAs($owner)->post('/team/invitations', ['email' => 'mate@example.com', 'role' => 'member'])->assertSessionHas('invite_link');
    $link = session('invite_link');
    $this->actingAs(User::factory()->create())->post($link)->assertForbidden();
    $this->actingAs($mate = User::factory()->create(['email' => 'mate@example.com']))->post($link)->assertRedirect(route('dashboard'));
    expect($mate->companies()->sole()->pivot->role)->toBe('member')->and(Invitation::query()->withoutGlobalScopes()->count())->toBe(0);
    $this->get('/profile')->assertForbidden();
    $this->get('/billing')->assertForbidden();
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
    $this->actingAs($user)->travel(16)->days();
    $this->post('/profile/equipment', ['type' => 'Mixer', 'quantity' => 1, 'ownership' => 'owned'])->assertSessionMissing('error');
    $this->travel(2)->days();
    $this->post('/profile/equipment', ['type' => 'Roller', 'quantity' => 1, 'ownership' => 'owned'])->assertSessionHas('error');
    expect(DB::table('equipment')->count())->toBe(1);
    $this->get('/profile')->assertOk();
    $this->get('/billing')->assertOk();
    $this->get('/settings/export')->assertOk()->assertSee('Mixer');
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
            'company' => $other->current_company_id, 'user' => $other->id, 'payment' => 1, 'invoice' => 1,
        ];
    });
    $this->actingAs(companyOwner());
    $checked = 0;
    foreach (Route::getRoutes() as $route) {
        $names = array_diff($route->parameterNames(), ['section', 'tender']);
        if ($names === [] || ! in_array('verified', $route->middleware(), true) || str_starts_with((string) $route->getName(), 'invitations.')) {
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
    $this->actingAs($user)->delete('/settings/account', ['current_password' => 'password'])->assertRedirect(route('home'));
    expect(DB::table('company_profiles')->count())->toBe(0)->and($user->fresh()->email)->toStartWith('deleted-');
    $this->assertGuest();
});

it('seeds every template with fields', fn () => expect(StdTemplate::query()->with('versions')->get()->every(fn ($template) => $template->versions[0]->definition['fields'] !== []))->toBeTrue());

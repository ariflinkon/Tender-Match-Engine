<?php

use App\Models\User;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Pipeline\Models\ChecklistItem;
use App\Modules\Pipeline\Models\TrackedTender;
use App\Modules\Site\Entitlements;
use App\Modules\Site\MainSite;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->seed(ReferenceSeeder::class);
    config(['tender.site.secret' => 'shared-secret', 'tender.base_path' => '/tender']);
    Http::preventStrayRequests();
});

/** @return array<string, mixed> */
function siteAnswer(array $user = [], ?array $access = [], string $area = 'app'): array
{
    return ['ok' => true, 'area' => $area, 'user' => $user + ['id' => 12, 'name' => 'Test Person', 'email' => 'person@example.com', 'email_verified' => false, 'phone' => null, 'company' => null, 'locale' => 'bn', 'admin' => false],
        'access' => $access === null ? null : $access + ['license' => 'LIC-1', 'plan' => 'pro', 'trial' => false, 'starts_at' => time() - 60, 'ends_at' => time() + 30 * 86400, 'active' => true]];
}

/** Goes to the main site and comes back with a code. */
function signInFromSite(string $start = '/login'): TestResponse
{
    parse_str((string) parse_url(test()->get($start)->headers->get('Location'), PHP_URL_QUERY), $query);

    return test()->get('/sso?code=abc123&state='.$query['state']);
}

function fromSite(string $path, array $data, string $secret = 'shared-secret', int $age = 0, string $direction = 'site-to-tool'): TestResponse
{
    $body = json_encode((object) $data);
    $time = (string) (time() - $age);

    return test()->call('POST', $path, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_GX_TIMESTAMP' => $time,
        'HTTP_X_GX_SIGNATURE' => hash_hmac('sha256', "$direction\n$path\n$time\n".hash('sha256', $body), $secret)], $body);
}

it('has no public pages of its own', function () {
    $this->get('/')->assertRedirect('https://geckox.net/tenders');
    $this->get('/register')->assertRedirect('https://geckox.net/tenders#pricing');
    $this->get('/page/privacy')->assertRedirect('https://geckox.net/privacy-policy');
    $this->get('/login')->assertRedirectContains('https://geckox.net/tools/geckox-tender/open?state=');
});

it('signs a customer in with the geckox.net account', function () {
    Http::fake(['geckox.net/api/tools/geckox-tender/session' => Http::response(siteAnswer())]);
    signInFromSite('/login?to=/tenders?scope=all')->assertRedirect(url('/tender/tenders?scope=all'));
    $user = User::query()->sole();
    $this->assertAuthenticatedAs($user);
    expect($user->only(['geckox_id', 'email', 'admin_role']))->toBe(['geckox_id' => 12, 'email' => 'person@example.com', 'admin_role' => null]);
    Http::assertSent(fn (Request $request): bool => $request['code'] === 'abc123' && $request->header('X-GX-Signature')[0] === app(MainSite::class)->sign('tool-to-site', '/api/tools/geckox-tender/session', $request->header('X-GX-Timestamp')[0], $request->body()));

    $answer = $this->post('/logout');
    $this->assertGuest();
    expect($answer->headers->get('Location'))->toStartWith('https://geckox.net/tools/geckox-tender/close?time=');
});

it('refuses a code this browser did not ask for, a used one and an outside address', function () {
    Http::fake(['geckox.net/*' => Http::response(['ok' => false], 422)]);
    $this->get('/sso?code=abc123&state='.str_repeat('x', 40))->assertRedirect(route('sign-in.problem'));
    Http::assertNothingSent();
    signInFromSite()->assertRedirect(route('sign-in.problem'));
    $this->get('/sign-in-problem')->assertInertia(fn ($page) => $page->component('sign-in-problem'));
    $this->assertGuest();
    foreach (['//evil.example', 'https://evil.example', '/\\evil.example'] as $to) {
        $this->get('/login?to='.urlencode($to))->assertSessionMissing('url.intended');
    }
});

it('does not hand an older account to an unverified email', function () {
    $old = User::factory()->create(['email' => 'person@example.com']);
    Http::fake(['geckox.net/*' => Http::sequence()->push(siteAnswer())->push(siteAnswer(['email_verified' => true]))]);
    signInFromSite()->assertRedirect(route('sign-in.problem'));
    $this->assertGuest();
    signInFromSite()->assertRedirect(route('dashboard'));
    expect($old->fresh()->geckox_id)->toBe(12);
});

it('keeps a suspended person out without a loop', function () {
    User::factory()->create(['geckox_id' => 12, 'suspended_at' => now()]);
    Http::fake(['geckox.net/*' => Http::response(siteAnswer())]);
    signInFromSite()->assertRedirect(route('sign-in.problem'));
    $owner = companyOwner();
    $owner->forceFill(['suspended_at' => now()])->save();
    $this->actingAs($owner)->get('/dashboard')->assertRedirect(route('sign-in.problem'));
});

it('opens the admin only for an administrator with a code from the phone', function () {
    Http::fake(['geckox.net/*' => Http::sequence()->push(siteAnswer(area: 'admin'))->push(siteAnswer(['admin' => true], area: 'admin'))]);
    $this->get('/admin')->assertRedirect(route('admin.sign-in'));
    signInFromSite('/admin/sign-in')->assertForbidden();
    signInFromSite('/admin/sign-in')->assertRedirect(route('admin.login'));
    $this->get('/admin')->assertRedirect(route('admin.sign-in'));
    $this->get('/admin/login')->assertInertia(fn ($page) => $page->component('admin/login')->where('qr', fn ($qr) => str_contains($qr, '<svg')));
    $this->post('/admin/login', ['code' => '000000'])->assertSessionHasErrors('code');
    $secret = decrypt(User::query()->sole()->two_factor_secret);
    $this->post('/admin/login', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertRedirect(route('admin.overview'));
    $this->get('/admin')->assertOk();
    $this->assertGuest('web');
});

it('closes the admin when the main site takes the role away', function () {
    $user = User::factory()->withTwoFactor()->create(['geckox_id' => 12]);
    $user->forceFill(['admin_role' => 'super_admin'])->save();
    Http::fake(['geckox.net/*' => Http::response(['ok' => true, 'exists' => true, 'admin' => false, 'access' => null])]);
    $this->actingAs($user, 'admin')->get('/admin')->assertRedirect(route('admin.sign-in'));
    expect($user->fresh()->admin_role)->toBeNull();
});

it('follows what was bought, renewed and refunded', function () {
    $user = companyOwner();
    $answers = [siteAnswer(access: ['plan' => 'business'])['access'], siteAnswer(access: ['active' => false])['access'], null];
    Http::fake(['geckox.net/*' => Http::sequence()->push(['ok' => true, 'admin' => false, 'access' => $answers[0]])->push(['ok' => true, 'admin' => false, 'access' => $answers[1]])->push(['ok' => true, 'admin' => false, 'access' => $answers[2]])->pushStatus(500)]);
    $row = fn (): Subscription => Subscription::query()->with('plan')->sole();
    $this->actingAs($user)->get('/plan')->assertInertia(fn ($page) => $page->component('plan')->where('access.plan_code', 'business')->where('access.state', 'active'));
    expect($row()->is_trial)->toBeFalse();
    foreach ([1, 2, 3] as $time) {
        $this->travel(20)->minutes();
        $this->get('/plan')->assertInertia(fn ($page) => $page->where('access.state', 'read_only'));
    }
    Http::assertSentCount(4);
});

it('asks again for everyone once a day', function () {
    $user = companyOwner();
    Http::fake(['geckox.net/*' => Http::response(['ok' => true, 'admin' => false, 'access' => siteAnswer()['access']])]);
    app(Entitlements::class)->refreshAll();
    app(Entitlements::class)->refreshAll();
    Http::assertSentCount(1);
    expect($user->fresh()->access['plan'])->toBe('pro');
});

it('gives the main site the open facts only, and only when the call is signed', function () {
    $tender = openTender(['title' => 'Road work', 'nature' => 'Goods']);
    openTender(['closes_at' => now()->subDay()]);
    $answer = fromSite('/site/tenders', ['nature' => 'Goods'])->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $tender->id);
    $long = openTender(['title' => 'Cylinder transport', 'nature' => 'Physical Services']);
    $frame = openTender(['title' => 'Paper', 'nature' => 'Goods (Framework Agreement)']);
    fromSite('/site/tenders', ['nature' => 'Services'])->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $long->id)->assertJsonPath('rows.0.nature', 'Services');
    fromSite('/site/tenders', ['nature' => 'Goods'])->assertJsonPath('total', 2)->assertJsonFragment(['id' => $frame->id]);
    expect(array_keys($answer->json('rows.0')))->toBe(['id', 'external_id', 'title', 'nature', 'method', 'district_en', 'district_bn', 'published_at', 'closes_at']);
    fromSite("/site/tenders/{$tender->id}", [])->assertOk()->assertJsonPath('tender.title', 'Road work');
    fromSite('/site/tenders', [], 'wrong')->assertUnauthorized();
    fromSite('/site/tenders', [], age: 90)->assertUnauthorized();
    fromSite('/site/tenders', [], direction: 'tool-to-site')->assertUnauthorized();
});

it('checks the papers of a tender against the company and turns the rest into tasks', function () {
    $user = companyOwner();
    $company = $user->current_company_id;
    foreach ([['trade_licence', '2099-06-30'], ['vat_certificate', null], ['tax_certificate', now()->addDays(3)->toDateString()]] as [$type, $date]) {
        DB::table('company_documents')->insert(['company_id' => $company, 'type' => $type, 'expires_on' => $date, 'created_at' => now(), 'updated_at' => now()]);
    }
    $tender = openTender(['document_last_sale_at' => now()->addDays(19), 'opens_at' => now()->addDays(20)]);
    $this->actingAs($user)->get("/tenders/{$tender->id}")->assertInertia(function ($page) {
        $papers = collect($page->toArray()['props']['guide']['papers'])->pluck('state', 'key');
        expect($papers->only(['trade_licence', 'vat_certificate', 'tax_certificate', 'bank_paper', 'security'])->all())->toBe(['trade_licence' => 'ready', 'tax_certificate' => 'expires', 'vat_certificate' => 'ready', 'bank_paper' => 'missing', 'security' => 'make'])
            ->and($papers)->not->toHaveKeys(['enlistment', 'electrical_licence']);

        return $page->component('tenders/show');
    });
    $this->post("/tenders/{$tender->id}/plan")->assertRedirect(route('pipeline.show', TrackedTender::query()->withoutGlobalScopes()->sole()->id));
    $count = ChecklistItem::query()->count();
    $this->post("/tenders/{$tender->id}/plan");
    expect($count)->toBeGreaterThan(8)->and(ChecklistItem::query()->count())->toBe($count);
});

it('gives saved tenders as a private calendar', function () {
    $user = companyOwner();
    $tender = openTender(['title' => 'সড়ক, মেরামত; '.str_repeat('দীর্ঘ ', 30)]);
    openTender(['title' => 'Not saved']);
    $this->actingAs($user)->post("/tenders/{$tender->id}/track");
    $address = $this->get('/pipeline')->viewData('page')['props']['calendar'];
    $this->app['auth']->forgetGuards();
    $file = $this->get($address)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
    expect($file)->toContain("UID:tender-{$tender->id}-closes@geckox.net")->toContain('DTSTART:'.$tender->closes_at->utc()->format('Ymd\THis\Z'))->toContain('TRIGGER:-P3D')->not->toContain('Not saved')
        ->and(collect(explode("\r\n", $file))->every(fn (string $line): bool => strlen($line) <= 75 && mb_check_encoding($line)))->toBeTrue()
        ->and(str_replace("\r\n ", '', $file))->toContain('সড়ক\\, মেরামত\\;');
    $this->get(str_replace("/{$user->id}/", '/'.companyOwner()->id.'/', $address))->assertNotFound();
    $this->actingAs($user)->post('/settings/calendar')->assertSessionHas('success');
    $this->get($address)->assertNotFound();
    $this->get("/tenders/{$tender->id}/calendar")->assertOk()->assertDownload("tender-{$tender->external_id}.ics");
});

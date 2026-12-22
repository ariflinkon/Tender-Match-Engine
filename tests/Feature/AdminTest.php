<?php

use App\Models\User;
use App\Modules\Admin\Backup;
use App\Modules\Admin\Models\AuditLog;
use App\Modules\Ingestion\CircuitBreaker;
use App\Modules\Ingestion\Models\ParseFailure;
use App\Modules\Ingestion\Models\RawPage;
use App\Modules\Tenders\Models\Tender;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => $this->seed(ReferenceSeeder::class));

function admin(): User
{
    $user = User::factory()->withTwoFactor()->create();
    $user->forceFill(['admin_role' => 'super_admin', 'geckox_id' => fake()->unique()->numberBetween(1, 999999)])->save();

    return $user;
}

it('keeps out admins without two-factor, customers and other addresses', function () {
    $user = admin();
    $user->forceFill(['two_factor_confirmed_at' => null])->save();
    $this->actingAs($user, 'admin')->get('/admin')->assertRedirect(route('admin.sign-in'));
    $this->actingAs(User::factory()->withTwoFactor()->create(), 'admin')->get('/admin')->assertRedirect(route('admin.sign-in'));
    config(['tender.admin_ips' => ['10.0.0.1']]);
    $this->actingAs(admin(), 'admin')->get('/admin')->assertNotFound();
});

it('opens every area for an administrator', function () {
    $this->actingAs(admin(), 'admin');
    foreach (['', 'collector', 'quality', 'rules', 'matches', 'customers', 'content', 'security'] as $area) {
        $this->get("/admin/$area")->assertOk();
    }
});

it('guards every admin route', function () {
    foreach (Route::getRoutes() as $route) {
        if (str_starts_with((string) $route->getName(), 'admin.') && ! in_array($route->getName(), ['admin.sign-in', 'admin.login', 'admin.login.store', 'admin.logout'], true)) {
            expect(collect($route->middleware())->contains(fn (string $name): bool => str_starts_with($name, 'admin')))->toBeTrue($route->uri());
        }
    }
});

it('resumes the collector only with a reason, and logs who did it', function () {
    $this->actingAs($admin = admin(), 'admin');
    $this->post('/admin/collector/switch', ['action' => 'resume', 'reason' => ''])->assertSessionHasErrors('reason');
    $this->post('/admin/collector/switch', ['action' => 'resume', 'reason' => 'Permission received'])->assertSessionHasNoErrors();
    expect(app(CircuitBreaker::class)->state('egp')->circuit)->toBe('running')->and(AuditLog::query()->where('event', 'collector.running')->sole()->user_id)->toBe($admin->id);
});

it('edits, previews and restores rules', function () {
    $this->actingAs(admin(), 'admin')->get('/admin/rules')->assertOk();
    $first = DB::table('rule_versions')->where('active', true)->value('id');
    $this->post('/admin/rules/phrases', ['work_type_code' => 'roads', 'phrase' => 'link lane', 'negative' => false])->assertSessionHasNoErrors();
    $this->postJson('/admin/rules/preview', ['title' => 'Link lane'])->assertJson(['roads' => 'link lane']);
    $this->post('/admin/rules/weights', ['note' => 'x', 'weights' => ['work_type' => 50, 'past_work' => 20, 'district' => 15, 'value' => 15, 'method_time' => 10]])->assertSessionHasErrors('weights');
    $this->post("/admin/rules/versions/$first/restore")->assertSessionHasNoErrors();
    $this->postJson('/admin/rules/preview', ['title' => 'Link lane'])->assertExactJson([]);
    $template = DB::table('std_templates')->where('code', 'e-PW3')->value('id');
    $definition = json_decode(DB::table('std_template_versions')->where('std_template_id', $template)->value('definition'), true);
    $this->post("/admin/rules/templates/$template", ['definition' => json_encode($definition)])->assertSessionHasNoErrors();
    $this->post("/admin/rules/templates/$template", ['definition' => '{"fields":[{"clause":"x"}]}'])->assertSessionHasErrors('definition');
    $this->post("/admin/rules/templates/$template/activate", ['version' => 1])->assertSessionHasNoErrors();
    expect(DB::table('std_templates')->where('id', $template)->value('active_version'))->toEqual(1);
});

it('imports a saved notice and a CSV, and refuses a bad row', function () {
    $this->actingAs(admin(), 'admin');
    $this->post('/admin/quality/import', ['file' => UploadedFile::fake()->createWithContent('notice.html', savedPage('notice.html'))])->assertSessionHasNoErrors();
    $csv = "external_id,title,office,closes_at,security_amount\n900009,Repair of road,LGED,28-Dec-2030 23:00,4 lakh\n";
    $this->post('/admin/quality/import', ['file' => UploadedFile::fake()->createWithContent('t.csv', $csv)])->assertSessionHasNoErrors();
    expect(Tender::query()->pluck('external_id')->all())->toBe(['900001', '900009'])->and(Tender::query()->latest('id')->first()->estimate->confidence)->toBe('security_bound');
    $this->post('/admin/quality/import', ['file' => UploadedFile::fake()->createWithContent('t.csv', "external_id,title,office,closes_at\n1,a,b,tomorrow\n")])->assertSessionHasErrors('file');
});

it('reads a failed page again after a fix', function () {
    $page = RawPage::query()->create(['source' => 'egp', 'kind' => 'notice', 'ref' => '900001', 'body' => base64_encode(gzencode(savedPage('notice.html'))), 'created_at' => now()]);
    $failure = ParseFailure::query()->create(['source' => 'egp', 'kind' => 'notice', 'ref' => '900001', 'reason' => 'x', 'parser_version' => 1, 'raw_page_id' => $page->id]);
    $this->actingAs(admin(), 'admin')->post("/admin/quality/failures/{$failure->id}/retry");
    expect(Tender::query()->count())->toBe(1)->and($failure->fresh()->resolved_at)->not->toBeNull();
});

it('shows customer data to support only while consent runs', function () {
    $owner = companyOwner();
    $support = admin();
    $this->actingAs($support, 'admin')->get("/admin/customers/{$owner->current_company_id}")->assertOk();
    $this->get("/admin/customers/{$owner->current_company_id}/support")->assertForbidden();
    $this->actingAs($owner)->post('/support-consent', ['allow' => true])->assertSessionHasNoErrors();
    $this->actingAs($support, 'admin')->get("/admin/customers/{$owner->current_company_id}/support")->assertOk();
    $this->travel(25)->hours();
    $this->get("/admin/customers/{$owner->current_company_id}/support")->assertForbidden();
    expect(AuditLog::query()->where('event', 'support.viewed')->count())->toBe(1);
});

it('starts the collector from the server, with a reason and never after a refusal', function () {
    $circuit = app(CircuitBreaker::class);
    $circuit->resume('egp', 'test', null);
    DB::table('source_states')->update(['circuit' => 'open', 'reason' => 'HTTP 403']);
    $this->artisan('collector:start', ['--reason' => 'The owner asked'])->assertFailed();
    expect($circuit->state('egp')->circuit)->toBe('open');
    DB::table('source_states')->update(['circuit' => 'paused']);
    $this->artisan('collector:start', ['source' => 'bppa', '--reason' => 'The owner asked'])->assertFailed();
    $this->artisan('collector:start')->assertFailed();
    $this->artisan('collector:start', ['--reason' => 'The owner asked'])->assertSuccessful();
    expect($circuit->state('egp')->circuit)->toBe('running')->and(DB::table('source_runs')->count())->toBe(1);
});

it('gives an administrator who lost the phone a new code', function () {
    $user = admin();
    $this->artisan('admin:reset-code', ['id' => $user->id])->assertSuccessful();
    expect($user->fresh()->two_factor_confirmed_at)->toBeNull();
    $this->artisan('admin:reset-code', ['id' => companyOwner()->id])->assertFailed();
});

it('restores an encrypted backup, and refuses a damaged one', function () {
    Storage::fake('local');
    config(['tender.backup.key' => base64_encode(random_bytes(32))]);
    $owner = companyOwner(['tin' => '123']);
    $file = app(Backup::class)->run();
    expect(Storage::disk('local')->get($file))->not->toContain($owner->email);
    DB::table('company_profiles')->delete();
    $owner->forceFill(['name' => 'Changed'])->save();
    DB::statement('PRAGMA defer_foreign_keys = ON'); // The test itself runs in a transaction, where SQLite cannot switch keys off.
    app(Backup::class)->restore($file);
    expect(DB::table('company_profiles')->count())->toBe(1)->and($owner->fresh()->name)->not->toBe('Changed');
    Storage::disk('local')->put($file, substr(Storage::disk('local')->get($file), 0, -40));
    expect(fn () => app(Backup::class)->restore($file))->toThrow(RuntimeException::class);
});

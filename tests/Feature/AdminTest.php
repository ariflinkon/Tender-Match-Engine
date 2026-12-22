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
use PragmaRX\Google2FA\Google2FA;

beforeEach(fn () => $this->seed(ReferenceSeeder::class));

function admin(string $role = 'super_admin'): User
{
    $user = User::factory()->withTwoFactor()->create();
    $user->forceFill(['admin_role' => $role])->save();

    return $user;
}

it('needs the password and a one-time code', function () {
    $secret = (new Google2FA)->generateSecretKey();
    $user = admin();
    $user->forceFill(['two_factor_secret' => encrypt($secret)])->save();
    $this->actingAs($user)->get('/admin')->assertRedirect(route('admin.login'));
    $login = ['email' => $user->email, 'password' => 'password'];
    $this->post('/admin/login', $login + ['code' => '000000'])->assertSessionHasErrors('email');
    $this->post('/admin/login', $login + ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertRedirect(route('admin.overview'));
    $this->get('/admin')->assertOk();
    expect(AuditLog::query()->pluck('event')->all())->toContain('admin.login_failed')->toContain('admin.login');
});

it('keeps out admins without two-factor, customers and other addresses', function () {
    $user = admin();
    $user->forceFill(['two_factor_confirmed_at' => null])->save();
    $this->actingAs($user, 'admin')->get('/admin')->assertRedirect(route('admin.login'));
    $this->actingAs(User::factory()->withTwoFactor()->create(), 'admin')->get('/admin')->assertRedirect(route('admin.login'));
    config(['tender.admin_ips' => ['10.0.0.1']]);
    $this->actingAs(admin(), 'admin')->get('/admin')->assertNotFound();
});

it('opens each area only for its roles', function (string $role, array $open) {
    $this->actingAs(admin($role), 'admin');
    foreach (['collector', 'quality', 'rules', 'matches', 'customers', 'content', 'billing', 'security'] as $area) {
        $this->get("/admin/$area")->assertStatus(in_array($area, $open, true) ? 200 : 403);
    }
})->with([['data_editor', ['collector', 'quality', 'rules', 'matches']], ['support', ['matches', 'customers', 'content']], ['finance', ['customers', 'billing']], ['super_admin', ['collector', 'quality', 'rules', 'matches', 'customers', 'content', 'billing', 'security']]]);

it('guards every admin route', function () {
    foreach (Route::getRoutes() as $route) {
        if (str_starts_with((string) $route->getName(), 'admin.') && ! in_array($route->getName(), ['admin.login', 'admin.login.store', 'admin.logout'], true)) {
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
    $support = admin('support');
    $this->actingAs($support, 'admin')->get("/admin/customers/{$owner->current_company_id}")->assertOk();
    $this->get("/admin/customers/{$owner->current_company_id}/support")->assertForbidden();
    $this->actingAs($owner)->post('/support-consent', ['allow' => true])->assertSessionHasNoErrors();
    $this->actingAs($support, 'admin')->get("/admin/customers/{$owner->current_company_id}/support")->assertOk();
    $this->travel(25)->hours();
    $this->get("/admin/customers/{$owner->current_company_id}/support")->assertForbidden();
    expect(AuditLog::query()->where('event', 'support.viewed')->count())->toBe(1);
});

it('records a bank payment, extends time and notes a refund', function () {
    $owner = companyOwner();
    $id = $owner->current_company_id;
    $this->actingAs(admin(), 'admin');
    $this->post("/admin/customers/$id/payments", ['plan' => 2, 'months' => 3, 'reference' => 'BANK-1', 'reason' => 'Paid by bank'])->assertSessionHasNoErrors();
    expect(DB::table('payments')->sole()->status)->toBe('paid')->and(DB::table('invoices')->count())->toBe(1);
    $this->post("/admin/customers/$id/extend", ['days' => 7, 'reason' => 'Goodwill'])->assertSessionHasNoErrors();
    $this->post('/admin/payments/'.DB::table('payments')->value('id').'/refund', ['reason' => 'Asked for it', 'end_access' => true])->assertSessionHasNoErrors();
    expect(DB::table('payments')->sole()->status)->toBe('refunded');
    foreach (['/admin/billing', '/admin/customers', '/admin/security'] as $url) {
        $this->get($url)->assertOk();
    }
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

it('corrects only the domain of a mistyped email', function () {
    $user = User::factory()->create(['email' => 'someone@gmaio.com']);
    $this->artisan('user:fix-domain', ['id' => $user->id, 'email' => 'other@gmail.com'])->assertFailed();
    expect($user->fresh()->email)->toBe('someone@gmaio.com');
    $this->artisan('user:fix-domain', ['id' => $user->id, 'email' => 'Someone@gmail.com'])->assertSuccessful();
    expect($user->fresh()->email)->toBe('someone@gmail.com');
});

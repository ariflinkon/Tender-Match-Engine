<?php

use App\Models\User;
use App\Modules\Admin\Models\Announcement;
use App\Modules\Admin\Models\AuditLog;
use App\Modules\Companies\Models\Company;
use App\Modules\Ingestion\CircuitBreaker;
use App\Modules\Matching\Models\RuleVersion;
use App\Modules\Tenders\Models\Tender;
use App\Modules\Tenders\Models\WorkTypePhrase;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    config(['tender.site.secret' => 'shared-secret']);
    $this->seed(ReferenceSeeder::class);
});

function siteAdmin(string $action, array $data = [], string $secret = 'shared-secret'): TestResponse
{
    $body = json_encode((object) $data);
    $time = (string) time();
    $path = "/site/admin/$action";

    return test()->call('POST', $path, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_GX_TIMESTAMP' => $time,
        'HTTP_X_GX_SIGNATURE' => hash_hmac('sha256', "site-to-tool\n$path\n$time\n".hash('sha256', $body), $secret)], $body);
}

/** @return array<string, mixed> */
function byAdmin(array $data = []): array
{
    return $data + ['admin' => 7, 'reason' => 'A good reason', 'request' => (string) Str::uuid()];
}

it('answers only signed calls, and only the listed ones', function () {
    siteAdmin('overview', [], 'wrong')->assertUnauthorized();
    siteAdmin('collector/switch', byAdmin(['action' => 'resume']), 'wrong')->assertUnauthorized();
    foreach (['security', 'support', 'nothing'] as $action) {
        siteAdmin($action)->assertNotFound();
    }
    expect(app(CircuitBreaker::class)->state('egp')->circuit)->toBe('paused');
});

it('reads every screen, without what the app shares with its own pages', function () {
    $company = Company::query()->findOrFail(companyOwner()->current_company_id);
    foreach (['overview' => 'stats', 'collector' => 'runs', 'quality' => 'failures', 'matches' => 'rows', 'rules' => 'types', 'customers' => 'rows', 'content' => 'announcements'] as $action => $key) {
        $data = siteAdmin($action)->assertOk()->json('data');
        expect($data)->toHaveKey($key)->not->toHaveKeys(['auth', 'admin', 'flash']);
    }
    siteAdmin('customers', ['q' => $company->name])->assertJsonPath('data.rows.total', 1);
    siteAdmin('customers', ['q' => 'nobody at all'])->assertJsonPath('data.rows.total', 0);
    siteAdmin('customer', ['company' => $company->id])->assertJsonPath('data.company.name', $company->name)->assertJsonStructure(['data' => ['access' => ['state'], 'users']]);
    siteAdmin('customer', ['company' => 999999])->assertNotFound();
    siteAdmin('rules/preview', ['title' => 'Construction of road'])->assertOk();
});

it('changes something only with a person and a reason, once, and writes it down', function () {
    siteAdmin('collector/switch', ['action' => 'resume'])->assertJsonValidationErrors(['admin', 'reason', 'request']);
    siteAdmin('collector/switch', $call = byAdmin(['action' => 'resume']))->assertOk()->assertJsonPath('ok', true);
    expect(app(CircuitBreaker::class)->state('egp')->circuit)->toBe('running');
    siteAdmin('collector/switch', $call)->assertConflict();
    expect(AuditLog::query()->where('event', 'site-admin.collector/switch')->sole()->data)->toMatchArray(['geckox_admin' => 7, 'reason' => 'A good reason']);

    $admin = User::factory()->create();
    $admin->forceFill(['geckox_id' => 7, 'admin_role' => 'super_admin'])->save();
    siteAdmin('collector/switch', byAdmin(['action' => 'pause']))->assertOk();
    expect(AuditLog::query()->where('event', 'collector.paused')->sole()->user_id)->toBe($admin->id);
    $admin->forceFill(['suspended_at' => now()])->save();
    siteAdmin('collector/switch', byAdmin(['action' => 'resume']))->assertForbidden();
});

it('edits and restores the rules', function () {
    $first = siteAdmin('rules')->json('data.active');
    siteAdmin('phrases/add', byAdmin(['work_type_code' => 'roads', 'phrase' => 'link lane', 'negative' => false]))->assertOk();
    $phrase = WorkTypePhrase::query()->where('phrase', 'link lane')->sole();
    siteAdmin('phrases/delete', byAdmin(['phrase' => $phrase->id]))->assertOk();
    expect($phrase->fresh())->toBeNull();

    $weights = array_fill_keys(array_keys($first['weights']), 0);
    siteAdmin('rules/weights', byAdmin(['weights' => $weights, 'note' => 'Try']))->assertJsonValidationErrors('weights');
    $weights[array_key_first($weights)] = 100;
    siteAdmin('rules/weights', byAdmin(['weights' => $weights, 'note' => 'Try']))->assertOk();
    expect(RuleVersion::query()->where('active', true)->sole()->weights)->toEqual($weights);
    siteAdmin('rules/restore', byAdmin(['version' => $first['id']]))->assertOk();
    expect(RuleVersion::query()->where('active', true)->sole()->id)->toBe($first['id']);

    $template = siteAdmin('rules')->json('data.templates.0');
    siteAdmin('templates/save', byAdmin(['template' => $template['id'], 'definition' => '{}']))->assertJsonValidationErrors('definition');
    siteAdmin('templates/save', byAdmin(['template' => $template['id'], 'definition' => json_encode($template['versions'][0]['definition'])]))->assertOk();
    siteAdmin('templates/activate', byAdmin(['template' => $template['id'], 'version' => $template['active_version']]))->assertOk();
    expect(siteAdmin('rules')->json('data.templates.0'))->active_version->toBe($template['active_version'])->versions->toHaveCount(count($template['versions']) + 1);
});

it('imports a file, and says why it could not', function () {
    $csv = "external_id,title,office,closes_at\n990001,Road work,LGED,21-Dec-2099 23:00\n";
    siteAdmin('quality/import', byAdmin(['file_name' => 'list.csv', 'file_content' => base64_encode($csv)]))->assertOk();
    expect(Tender::query()->where('external_id', '990001')->exists())->toBeTrue();
    siteAdmin('quality/import', byAdmin(['file_name' => 'list.csv', 'file_content' => base64_encode('a,b')]))->assertJsonValidationErrors('file');
    siteAdmin('quality/import', byAdmin(['file_name' => 'list.php', 'file_content' => base64_encode($csv)]))->assertJsonValidationErrors('file');
    siteAdmin('quality/import', byAdmin())->assertJsonValidationErrors('file');
});

it('stops a company, and posts and ends a notice', function () {
    $company = Company::query()->findOrFail(companyOwner()->current_company_id);
    siteAdmin('customer/suspend', byAdmin(['company' => $company->id]))->assertOk();
    expect($company->fresh()->suspended_at)->not->toBeNull();
    siteAdmin('content/announce', byAdmin(['title' => 'Work tonight', 'body' => 'From 11 pm']))->assertOk();
    $notice = Announcement::query()->sole();
    siteAdmin('content/end', byAdmin(['announcement' => $notice->id]))->assertOk();
    expect($notice->fresh()->ends_at)->not->toBeNull();
});

it('says no when the collector cannot start', function () {
    siteAdmin('collector/run', byAdmin(['kind' => 'light']))->assertUnprocessable()->assertJsonPath('ok', false);
});

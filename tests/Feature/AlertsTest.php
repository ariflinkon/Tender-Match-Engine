<?php

use App\Modules\Alerts\AlertCenter;
use App\Modules\Alerts\Channels\PushChannel;
use App\Modules\Alerts\DailyBrief;
use App\Modules\Alerts\DeliverAlerts;
use App\Modules\Alerts\Models\AlertDelivery;
use App\Modules\Alerts\Models\AlertRule;
use App\Modules\Alerts\Models\PushSubscription;
use App\Modules\Alerts\Models\TelegramLink;
use App\Modules\Alerts\Reminders;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Companies\Models\CompanyDocument;
use App\Modules\Pipeline\Models\TrackedTender;
use App\Modules\Tenders\TenderAmended;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->travelTo('2026-12-22 06:00:00');
    $this->seed(ReferenceSeeder::class);
    $this->user = companyOwner();
    $this->company = currentCompanyOf($this->user);
});

function trackedBy($company, $tender): void
{
    app(CurrentCompany::class)->run($company, fn () => TrackedTender::query()->create(['tender_id' => $tender->id]));
}

it('A16 alerts once for one corrigendum on a tracked tender', function () {
    $tender = openTender();
    trackedBy($this->company, $tender);
    $changes = [['field' => 'closes_at', 'old' => 'a', 'new' => 'b']];
    TenderAmended::dispatch($tender, 1, $changes);
    TenderAmended::dispatch($tender, 1, $changes);
    expect(AlertDelivery::query()->where('channel', 'in_app')->count())->toBe(1)->and(AlertDelivery::query()->where('channel', 'email')->count())->toBe(1)
        ->and(AlertDelivery::query()->first()->body)->toContain('জমার শেষ সময়');
});

it('sends nothing twice when every job runs again', function () {
    trackedBy($this->company, openTender(['closes_at' => now()->addHours(20)]));
    app(CurrentCompany::class)->run($this->company, fn () => CompanyDocument::query()->create(['type' => 'trade_licence', 'label' => 'ট্রেড লাইসেন্স', 'expires_on' => '2027-01-21']));
    $run = function (): void {
        app(Reminders::class)->documents();
        app(Reminders::class)->closings();
        app(DailyBrief::class)->sendAll();
        app(DeliverAlerts::class)->run();
    };
    $run();
    $count = AlertDelivery::query()->count();
    $run();
    expect(AlertDelivery::query()->count())->toBe($count)->and(AlertDelivery::query()->where('type', 'document_expiry')->where('channel', 'in_app')->sole()->title)->toContain('৩০')
        ->and(AlertDelivery::query()->where('status', 'pending')->count())->toBe(0);
});

it('waits out the quiet hours unless a closing is under 24 hours away', function () {
    $this->travelTo('2026-12-22 17:00:00'); // 23:00 in Dhaka
    app(AlertCenter::class)->send($this->company, 'amendment', 'x', ['title' => 't', 'fields' => 'f']);
    trackedBy($this->company, openTender(['closes_at' => now()->addHours(20)]));
    app(Reminders::class)->closings();
    expect(AlertDelivery::query()->where(['type' => 'amendment', 'channel' => 'email'])->sole()->send_after->toIso8601ZuluString())->toBe('2026-12-23T01:00:00Z')
        ->and(AlertDelivery::query()->where(['channel' => 'email'])->where('unique_key', 'like', '%:24:%')->sole()->send_after)->toEqual(now());
});

it('respects the mail limits', function () {
    config(['tender.mail_per_minute' => 2, 'tender.mail_per_day' => 3]);
    foreach (range(1, 5) as $n) {
        app(AlertCenter::class)->send($this->company, 'amendment', "k$n", ['title' => 't', 'fields' => 'f']);
    }
    $sent = fn (): int => AlertDelivery::query()->where(['channel' => 'email', 'status' => 'sent'])->count();
    app(DeliverAlerts::class)->run();
    expect($sent())->toBe(2);
    app(DeliverAlerts::class)->run();
    app(DeliverAlerts::class)->run();
    expect($sent())->toBe(3);
});

it('follows each user rule', function () {
    AlertRule::query()->create(['user_id' => $this->user->id, 'type' => 'amendment', 'frequency' => 'off', 'channels' => ['email']]);
    app(AlertCenter::class)->send($this->company, 'amendment', 'x', ['title' => 't', 'fields' => 'f']);
    app(AlertCenter::class)->send($this->company, 'match', 'x', ['title' => 't', 'closes' => '2026-12-30T10:00:00Z']);
    expect(AlertDelivery::query()->pluck('channel', 'type')->all())->toBe(['match' => 'in_app']);
});

it('tries a failed mail three times, then stops', function () {
    Mail::shouldReceive('send')->times(3)->andThrow(new RuntimeException('smtp down'));
    app(AlertCenter::class)->send($this->company, 'amendment', 'x', ['title' => 't', 'fields' => 'f']);
    foreach (range(1, 5) as $n) {
        app(DeliverAlerts::class)->run();
        $this->travel(20)->minutes();
    }
    expect(AlertDelivery::query()->where('channel', 'email')->sole()->status)->toBe('failed');
});

it('links Telegram with a one-time code', function () {
    config(['tender.telegram.token' => 'T', 'tender.telegram.secret' => 'S']);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    $this->actingAs($this->user)->post('/settings/telegram');
    $code = session('telegram_code');
    $body = ['message' => ['chat' => ['id' => 55, 'type' => 'private'], 'text' => "/start $code"]];
    $this->postJson('/telegram/webhook', $body)->assertNotFound();
    $this->postJson('/telegram/webhook', $body, ['X-Telegram-Bot-Api-Secret-Token' => 'S'])->assertOk();
    expect(TelegramLink::query()->sole()->chat_id)->toBe('55')->and(TelegramLink::query()->sole()->code_hash)->toBeNull();
});

it('signs a push that the browser maker can verify, and sends no content', function () {
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    openssl_pkey_export($key, $pem);
    config(['tender.push.private_key' => base64_encode($pem), 'tender.push.public_key' => 'PUB']);
    foreach (range(1, 20) as $n) {
        [, $token] = explode('t=', explode(',', PushChannel::authorization('https://fcm.googleapis.com/x'))[0]);
        [$head, $claims, $signature] = explode('.', $token);
        $raw = base64_decode(strtr($signature, '-_', '+/'));
        expect(strlen($raw))->toBe(64);
        $number = fn (string $bytes): string => (ord(ltrim($bytes, "\0")[0]) > 127 ? "\0" : '').ltrim($bytes, "\0");
        [$r, $s] = array_map($number, str_split($raw, 32));
        $der = "\x02".chr(strlen($r)).$r."\x02".chr(strlen($s)).$s;
        expect(openssl_verify("$head.$claims", "\x30".chr(strlen($der)).$der, openssl_pkey_get_details($key)['key'], OPENSSL_ALGO_SHA256))->toBe(1);
    }
    PushSubscription::query()->create(['user_id' => $this->user->id, 'endpoint_hash' => 'h', 'endpoint' => 'https://fcm.googleapis.com/x', 'public_key' => 'p', 'auth_token' => 'a']);
    Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
    app(AlertCenter::class)->send($this->company, 'amendment', 'x', ['title' => 'secret', 'fields' => 'f']);
    app(DeliverAlerts::class)->run();
    Http::assertSent(fn ($request) => $request->body() === '');
});

it('refuses a push address outside the known services', function (string $endpoint) {
    $this->actingAs($this->user)->postJson('/settings/push', ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'x', 'auth' => 'y']])->assertUnprocessable();
})->with(['https://127.0.0.1/x', 'https://evil.example/fcm.googleapis.com', 'http://fcm.googleapis.com/x', 'https://evilfcm.googleapis.com.example/x']);

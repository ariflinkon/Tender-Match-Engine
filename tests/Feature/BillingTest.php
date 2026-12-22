<?php

use App\Modules\Billing\Access;
use App\Modules\Billing\Gateways\EpsGateway;
use App\Modules\Billing\Gateways\FakeGateway;
use App\Modules\Billing\Models\Coupon;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\PaymentGateway;
use App\Modules\Billing\Payments;
use App\Modules\Billing\Pricing;
use App\Modules\Companies\Models\Company;
use App\Modules\Licensing\LicenseProvider;
use App\Modules\Licensing\Models\LicenseLink;
use App\Modules\Licensing\SyncLicense;
use Carbon\CarbonInterface;
use Database\Seeders\ReferenceSeeder;

beforeEach(function () {
    config(['tender.payment_gateway' => 'fake']);
    $this->travelTo('2026-12-22 06:00:00');
    $this->seed(ReferenceSeeder::class);
    $this->user = companyOwner();
    $this->company = currentCompanyOf($this->user);
    $this->actingAs($this->user);
});

function buy(string $plan, int $months = 1, ?string $coupon = null): Payment
{
    test()->post('/billing/checkout', ['plan' => Plan::query()->where('code', $plan)->value('id'), 'months' => $months, 'coupon' => $coupon])->assertRedirect();

    return Payment::query()->latest('id')->first();
}

it('prices every term as the plan table says', function (string $monthly, array $expected) {
    foreach ($expected as $months => $price) {
        expect((string) Pricing::term($monthly, $months))->toBe("$price.00");
    }
})->with([['499', [1 => 499, 3 => 1420, 6 => 2690, 12 => 4790]], ['1299', [3 => 3700, 6 => 7010, 12 => 12470]], ['2499', [3 => 7120, 6 => 13490, 12 => 23990]]]);

it('starts a plan only after the gateway confirms it', function () {
    $payment = buy('pro');
    $this->get("/billing/payments/{$payment->id}")->assertOk();
    expect($payment->fresh()->status)->toBe('pending')->and(app(Access::class)->state($this->company))->toBe('trial');
    FakeGateway::answer($payment);
    $this->get("/billing/payments/{$payment->id}")->assertInertia(fn ($page) => $page->where('payment.status', 'paid'));
    expect(app(Access::class)->state($this->company->fresh()))->toBe('active');
});

it('A15 activates once for three notifications', function () {
    $payment = buy('starter');
    FakeGateway::answer($payment);
    foreach (range(1, 3) as $n) {
        $this->postJson('/ipn/eps', ['Data' => $payment->merchant_transaction_id])->assertOk();
    }
    expect(Invoice::query()->count())->toBe(1)->and(Subscription::query()->sole()->ends_at->toDateString())->toBe('2027-02-05'); // 14 trial days, then one month
});

it('refuses a wrong amount, currency or ID', function (array $changes) {
    $payment = buy('pro');
    FakeGateway::answer($payment, 'paid', $changes);
    $this->postJson('/ipn/eps', ['Data' => $payment->merchant_transaction_id]);
    expect($payment->fresh()->status)->toBe('failed')->and(Invoice::query()->count())->toBe(0)->and(Subscription::query()->sole()->is_trial)->toBeTrue();
})->with([[['amount' => '1.00']], [['currency' => 'USD']], [['merchantTransactionId' => 'OTHER']]]);

it('gives nothing for a failed or cancelled payment', function (string $status) {
    $payment = buy('pro');
    FakeGateway::answer($payment, $status);
    $this->get("/billing/payments/{$payment->id}");
    expect($payment->fresh()->status)->toBe($status)->and(Invoice::query()->count())->toBe(0);
})->with(['failed', 'cancelled']);

it('picks up a late payment without the customer', function () {
    $payment = buy('pro');
    app(Payments::class)->recheckPending();
    expect($payment->fresh()->checked_at)->toBeNull();
    $this->travel(11)->minutes();
    FakeGateway::answer($payment);
    app(Payments::class)->recheckPending();
    expect($payment->fresh()->status)->toBe('paid');
});

it('credits unused days on an upgrade and delays a downgrade', function () {
    app(Payments::class)->activate(buy('pro'), 'x');
    Subscription::query()->sole()->update(['ends_at' => now()->addDays(15)]);
    $plan = Plan::query()->where('code', 'business')->first();
    $quote = Pricing::quote($plan, 1, Subscription::query()->with('plan')->sole(), null);
    expect($quote)->toMatchArray(['credit' => '649.50', 'total' => '1850.00']);
    app(Payments::class)->activate(buy('business'), 'y');
    expect(Subscription::query()->sole()->ends_at->toDateString())->toBe('2027-01-22');
    app(Payments::class)->activate(buy('starter'), 'z');
    $row = Subscription::query()->with('plan')->sole();
    expect($row->plan->code)->toBe('business')->and($row->ends_at->toDateString())->toBe('2027-02-22');
    $this->travelTo('2027-01-23');
    app(Payments::class)->applyPlanChanges();
    expect(Subscription::query()->with('plan')->sole()->plan->code)->toBe('starter');
});

it('counts a coupon only when it is paid', function () {
    Coupon::query()->create(['code' => 'EID10', 'percent_off' => 10, 'max_uses' => 1]);
    $payment = buy('pro', 1, 'eid10');
    expect($payment->amount)->toEqual('1170.00')->and(Coupon::query()->sole()->uses)->toBe(0);
    app(Payments::class)->activate($payment, 'x');
    $this->post('/billing/checkout', ['plan' => 1, 'months' => 1, 'coupon' => 'EID10'])->assertSessionHasErrors('coupon');
});

it('stops at the monthly analysis limit', function () {
    app(Payments::class)->activate(buy('starter'), 'x');
    $access = app(Access::class);
    $company = $this->company->fresh();
    expect(array_map(fn () => $access->consume($company, 'analyses'), range(1, 6)))->toBe([true, true, true, true, true, false])
        ->and($access->allows($company, 'jv_simulator'))->toBeFalse();
    $this->travelTo('2027-01-02');
    expect($access->consume($company, 'analyses'))->toBeTrue();
});

it('keeps access when the licence server is down, and syncs later', function () {
    $server = new class implements LicenseProvider
    {
        public bool $up = false;

        public function isReady(): bool
        {
            return true;
        }

        public function sync(Company $company, ?string $externalId, CarbonInterface $validUntil): string
        {
            return $this->up ? 'LIC-1' : throw new RuntimeException('down');
        }
    };
    $this->app->instance(LicenseProvider::class, $server);
    app(Payments::class)->activate(buy('pro'), 'x');
    expect(LicenseLink::query()->sole()->status)->toBe('failed')->and(app(Access::class)->state($this->company->fresh()))->toBe('active');
    $server->up = true;
    SyncLicense::reconcile();
    expect(LicenseLink::query()->sole()->only(['status', 'external_id']))->toBe(['status' => 'synced', 'external_id' => 'LIC-1']);
});

it('decrypts the documented notification format', function () {
    $key = str_repeat('k', 32);
    $iv = str_repeat('i', 16);
    $data = base64_encode($iv).':'.base64_encode(openssl_encrypt('{"a":1}', 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv));
    expect(EpsGateway::decrypt($data, $key))->toBe(['a' => 1])->and(EpsGateway::decrypt($data, 'wrong'))->toBeNull()->and(EpsGateway::decrypt('junk', $key))->toBeNull();
});

it('never uses the fake gateway in production', function () {
    $this->app['env'] = 'production';
    expect(app(PaymentGateway::class)->name())->toBe('none');
});

<?php

namespace App\Modules\Billing\Gateways;

use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\PaymentGateway;
use App\Modules\Billing\VerifiedPayment;
use Illuminate\Support\Facades\Cache;

/** Stands in for a gateway in development and tests. It cannot be selected in production. */
final class FakeGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function isReady(): bool
    {
        return true;
    }

    public function start(Payment $payment, string $returnUrl): string
    {
        if (config('tender.fake_payment') !== null) {
            self::answer($payment, config('tender.fake_payment'));
        }

        return $returnUrl;
    }

    /** @param array<string, string> $changes */
    public static function answer(Payment $payment, string $status = 'paid', array $changes = []): void
    {
        Cache::put("fake-gateway:{$payment->merchant_transaction_id}", $changes + [
            'status' => $status, 'merchantTransactionId' => $payment->merchant_transaction_id, 'amount' => (string) $payment->amount, 'currency' => 'BDT', 'gatewayTransactionId' => 'FAKE-'.$payment->id,
        ]);
    }

    public function verify(Payment $payment): VerifiedPayment
    {
        return new VerifiedPayment(...Cache::get("fake-gateway:{$payment->merchant_transaction_id}", ['status' => 'pending']));
    }

    public function readNotification(string $data): ?string
    {
        return $data === '' ? null : $data;
    }
}

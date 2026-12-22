<?php

namespace App\Modules\Billing\Gateways;

use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\PaymentGateway;
use App\Modules\Billing\VerifiedPayment;
use LogicException;

/** Used until a gateway is connected. Customers see that online payment is not open, and finance records payments by hand. */
final class NoGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'none';
    }

    public function isReady(): bool
    {
        return false;
    }

    public function start(Payment $payment, string $returnUrl): string
    {
        throw new LogicException('No payment gateway is connected.');
    }

    public function verify(Payment $payment): VerifiedPayment
    {
        return new VerifiedPayment('pending');
    }

    public function readNotification(string $data): ?string
    {
        return null;
    }
}

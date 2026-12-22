<?php

namespace App\Modules\Billing;

use App\Modules\Billing\Models\Payment;

interface PaymentGateway
{
    public function name(): string;

    public function isReady(): bool;

    /** Starts a payment and returns the address to send the customer to. */
    public function start(Payment $payment, string $returnUrl): string;

    /** Asks the gateway's server what happened. The customer's browser is never trusted for this. */
    public function verify(Payment $payment): VerifiedPayment;

    /** The merchant transaction ID inside a notification, or null when it is not genuine. */
    public function readNotification(string $data): ?string;
}

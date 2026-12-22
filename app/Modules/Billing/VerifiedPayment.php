<?php

namespace App\Modules\Billing;

/** A gateway's own answer about one payment. */
final readonly class VerifiedPayment
{
    /** @param string $status paid, pending, failed or cancelled */
    public function __construct(
        public string $status,
        public string $merchantTransactionId = '',
        public string $amount = '0',
        public string $currency = '',
        public string $gatewayTransactionId = '',
    ) {}
}

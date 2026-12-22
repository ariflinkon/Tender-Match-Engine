<?php

namespace App\Modules\Billing\Gateways;

use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\PaymentGateway;
use App\Modules\Billing\VerifiedPayment;
use LogicException;

/**
 * EPS. Only the notification format is public: JSON whose Data field holds "IV:CipherText", both Base64, AES-256-CBC.
 * The token, start and verify calls wait for EPS's own API document (docs/MISSING_INPUTS.md), so isReady() stays false.
 */
final class EpsGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'eps';
    }

    public function isReady(): bool
    {
        return false;
    }

    public function start(Payment $payment, string $returnUrl): string
    {
        throw new LogicException('EPS is not connected yet.');
    }

    public function verify(Payment $payment): VerifiedPayment
    {
        throw new LogicException('EPS is not connected yet.');
    }

    public function readNotification(string $data): ?string
    {
        // The field name inside the decrypted text is not documented yet.
        return null;
    }

    /** @return array<string, mixed>|null */
    public static function decrypt(string $data, string $key): ?array
    {
        $parts = explode(':', $data);
        if (count($parts) !== 2) {
            return null;
        }
        [$iv, $cipher] = array_map(fn (string $part): string|false => base64_decode($part, true), $parts);
        if ($iv === false || $cipher === false || strlen($iv) !== 16) {
            return null;
        }
        $plain = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        $decoded = $plain === false ? null : json_decode($plain, true);

        return is_array($decoded) ? $decoded : null;
    }
}

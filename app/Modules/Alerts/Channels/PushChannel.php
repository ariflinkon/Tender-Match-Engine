<?php

namespace App\Modules\Alerts\Channels;

use App\Modules\Alerts\Models\AlertDelivery;
use App\Modules\Alerts\Models\PushSubscription;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Browser push without a payload: the push only wakes the service worker, which then asks this app for the
 * newest unread alert. Nothing about the customer passes through the browser maker's push service.
 */
final class PushChannel implements Channel
{
    public function send(AlertDelivery $delivery): void
    {
        foreach (PushSubscription::query()->where('user_id', $delivery->user_id)->get() as $subscription) {
            if (! self::allowed($subscription->endpoint)) {
                $subscription->delete();

                continue;
            }
            $response = Http::timeout(10)->withOptions(['allow_redirects' => false])->withHeaders([
                'TTL' => '86400', 'Urgency' => 'normal', 'Content-Length' => '0', 'Authorization' => self::authorization($subscription->endpoint),
            ])->send('POST', $subscription->endpoint);
            if (in_array($response->status(), [404, 410], true)) {
                $subscription->delete();
            }
        }
    }

    public static function allowed(string $endpoint): bool
    {
        $host = (string) parse_url($endpoint, PHP_URL_HOST);

        return str_starts_with($endpoint, 'https://') && collect(config('tender.push.hosts'))->contains(fn (string $allowed): bool => $host === $allowed || str_ends_with($host, '.'.$allowed));
    }

    /** VAPID, RFC 8292: a JWT signed with ES256. The private key is a PEM, base64 encoded in .env. */
    public static function authorization(string $endpoint): string
    {
        $encode = fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        $audience = parse_url($endpoint, PHP_URL_SCHEME).'://'.parse_url($endpoint, PHP_URL_HOST);
        $token = $encode('{"typ":"JWT","alg":"ES256"}').'.'.$encode(json_encode(['aud' => $audience, 'exp' => now()->addHours(12)->timestamp, 'sub' => 'mailto:'.config('tender.support_email')], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        if (! openssl_sign($token, $der, (string) base64_decode(config('tender.push.private_key')), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The VAPID key cannot sign');
        }

        return 'vapid t='.$token.'.'.$encode(self::rawSignature($der)).', k='.config('tender.push.public_key');
    }

    /** OpenSSL gives an ASN.1 signature. JWT wants the two 32-byte numbers side by side. */
    private static function rawSignature(string $der): string
    {
        $offset = 2;
        $raw = '';
        for ($part = 0; $part < 2; $part++) {
            $length = ord($der[$offset + 1]);
            $raw .= str_pad(ltrim(substr($der, $offset + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $raw;
    }
}

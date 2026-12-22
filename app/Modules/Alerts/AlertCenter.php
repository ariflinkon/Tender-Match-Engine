<?php

namespace App\Modules\Alerts;

use App\Models\User;
use App\Modules\Alerts\Models\AlertDelivery;
use App\Modules\Alerts\Models\AlertRule;
use App\Modules\Alerts\Models\PushSubscription;
use App\Modules\Alerts\Models\TelegramLink;
use App\Modules\Billing\Access;
use App\Modules\Companies\Models\Company;
use App\Support\Money;
use Carbon\CarbonImmutable;

/** Queues alerts for each member by their own rules. A unique key per user and channel means nothing is sent twice. */
final class AlertCenter
{
    /** Type to its default frequency. Items set to "daily" still show in the app, and wait for the morning brief elsewhere. */
    public const TYPES = ['brief' => 'instant', 'match' => 'daily', 'closing' => 'instant', 'amendment' => 'instant', 'document_expiry' => 'instant', 'billing' => 'instant'];

    public const CHANNELS = ['in_app', 'email', 'push', 'telegram'];

    public function __construct(private Access $access) {}

    /** @param array<string, string|int> $params */
    public function send(Company $company, string $type, string $key, array $params, ?string $url = null, bool $urgent = false): void
    {
        foreach ($company->users()->get() as $user) {
            $this->sendTo($user, $company, $type, $key, $params, $url, $urgent);
        }
    }

    /** @param array<string, string|int> $params */
    public function sendTo(User $user, Company $company, string $type, string $key, array $params, ?string $url = null, bool $urgent = false): void
    {
        $rule = $this->rule($user, $type);
        if ($rule['frequency'] === 'off' && $type !== 'billing') {
            return;
        }
        $channels = $rule['frequency'] === 'instant' ? array_unique(['in_app', ...$this->available($user, $company, $rule['channels'])]) : ['in_app'];
        $params = $this->localise($params, $user);
        foreach ($channels as $channel) {
            AlertDelivery::query()->insertOrIgnore([
                'company_id' => $company->id, 'user_id' => $user->id, 'type' => $type, 'channel' => $channel,
                'unique_key' => mb_substr("$type:$key:{$company->id}:{$user->id}:$channel", 0, 190),
                'title' => mb_substr(__("alerts.$type.title", $params, $user->locale), 0, 250), 'body' => __("alerts.$type.body", $params, $user->locale), 'url' => $url,
                'status' => $channel === 'in_app' ? 'sent' : 'pending', 'sent_at' => $channel === 'in_app' ? now() : null,
                'send_after' => $urgent || $type === 'brief' ? now() : self::afterQuietHours(now()),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** @return array{frequency: string, channels: list<string>} */
    public function rule(User $user, string $type): array
    {
        $rule = AlertRule::query()->where(['user_id' => $user->id, 'type' => $type])->first();

        return ['frequency' => $rule->frequency ?? self::TYPES[$type], 'channels' => $rule->channels ?? ['email', 'push', 'telegram']];
    }

    /** Quiet hours run from 22:00 to 07:00 in Bangladesh. */
    public static function afterQuietHours(CarbonImmutable $time): CarbonImmutable
    {
        $local = $time->setTimezone('Asia/Dhaka');

        return match (true) {
            $local->hour >= 22 => $local->addDay()->setTime(7, 0)->utc(),
            $local->hour < 7 => $local->setTime(7, 0)->utc(),
            default => $time,
        };
    }

    /**
     * @param  list<string>  $wanted
     * @return list<string>
     */
    private function available(User $user, Company $company, array $wanted): array
    {
        return array_values(array_filter($wanted, fn (string $channel): bool => match ($channel) {
            // The address of their geckox.net account, where the licence and invoices go as well.
            'email' => $user->geckox_id !== null,
            'push' => filled(config('tender.push.private_key')) && PushSubscription::query()->where('user_id', $user->id)->exists(),
            'telegram' => filled(config('tender.telegram.token')) && $this->access->allows($company, 'telegram') && TelegramLink::query()->where('user_id', $user->id)->whereNotNull('chat_id')->exists(),
            default => false,
        }));
    }

    /**
     * Shows ISO times in Bangladesh time and in the reader's own digits.
     *
     * @param  array<string, string|int>  $params
     * @return array<string, string>
     */
    private function localise(array $params, User $user): array
    {
        return array_map(function (string|int $value) use ($user): string {
            $text = (string) $value;
            if (preg_match('/^\d{4}-\d{2}-\d{2}(T.*)?$/', $text, $part)) {
                $time = CarbonImmutable::parse($text)->locale($user->locale);
                $text = isset($part[1]) ? $time->setTimezone('Asia/Dhaka')->translatedFormat('j M Y, g:i A') : $time->translatedFormat('j M Y');
            }

            return $user->digits === 'bn' && $user->locale === 'bn' ? Money::toBanglaDigits($text) : Money::toEnglishDigits($text);
        }, $params);
    }
}

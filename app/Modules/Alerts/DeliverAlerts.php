<?php

namespace App\Modules\Alerts;

use App\Modules\Alerts\Channels\Channel;
use App\Modules\Alerts\Channels\EmailChannel;
use App\Modules\Alerts\Channels\PushChannel;
use App\Modules\Alerts\Channels\TelegramChannel;
use App\Modules\Alerts\Models\AlertDelivery;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Sends waiting alerts within the mail limits. Runs every minute. */
final class DeliverAlerts
{
    private const CHANNELS = ['email' => EmailChannel::class, 'push' => PushChannel::class, 'telegram' => TelegramChannel::class];

    private const MAX_ATTEMPTS = 3;

    public function run(int $seconds = 35): void
    {
        $until = now()->addSeconds($seconds);
        // Something that died halfway may have been sent, so it is marked and not repeated.
        AlertDelivery::query()->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))->update(['status' => 'unknown']);
        foreach (self::CHANNELS as $name => $class) {
            $room = $name === 'email' ? $this->mailRoom() : 50;
            $waiting = AlertDelivery::query()->with('user')->where(['status' => 'pending', 'channel' => $name])->where('send_after', '<=', now())->orderBy('id')->limit($room)->get();
            foreach ($waiting as $delivery) {
                if (now()->gte($until)) {
                    return;
                }
                // Claiming the row first keeps a second runner from sending the same alert.
                if (AlertDelivery::query()->whereKey($delivery->id)->where('status', 'pending')->update(['status' => 'sending', 'updated_at' => now()]) === 1) {
                    $delivery->setRawAttributes(['status' => 'sending'] + $delivery->getAttributes(), sync: true);
                    $this->deliver(app($class), $delivery);
                }
            }
        }
    }

    private function deliver(Channel $channel, AlertDelivery $delivery): void
    {
        if ($delivery->channel === 'email') {
            Cache::add($this->mailKey(), 0, now()->addDays(2));
            Cache::increment($this->mailKey());
        }
        try {
            $channel->send($delivery);
            $delivery->update(['status' => 'sent', 'sent_at' => now()]);
        } catch (Throwable $error) {
            report($error);
            $attempts = $delivery->attempts + 1;
            $delivery->update(['attempts' => $attempts, 'status' => $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending', 'send_after' => now()->addMinutes(5 * $attempts)]);
        }
    }

    private function mailRoom(): int
    {
        return max(0, min(config('tender.mail_per_minute'), config('tender.mail_per_day') - (int) Cache::get($this->mailKey(), 0)));
    }

    private function mailKey(): string
    {
        return 'mail-count:'.now()->toDateString();
    }
}

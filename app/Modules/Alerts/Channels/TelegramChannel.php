<?php

namespace App\Modules\Alerts\Channels;

use App\Modules\Alerts\Models\AlertDelivery;
use App\Modules\Alerts\Models\TelegramLink;
use Illuminate\Support\Facades\Http;

final class TelegramChannel implements Channel
{
    public function send(AlertDelivery $delivery): void
    {
        $chat = TelegramLink::query()->where('user_id', $delivery->user_id)->value('chat_id');
        if ($chat !== null) {
            self::message($chat, trim("{$delivery->title}\n\n{$delivery->body}\n\n{$delivery->url}"));
        }
    }

    public static function message(string $chat, string $text): void
    {
        Http::timeout(10)->post('https://api.telegram.org/bot'.config('tender.telegram.token').'/sendMessage', [
            'chat_id' => $chat, 'text' => mb_substr($text, 0, 4000), 'link_preview_options' => ['is_disabled' => true],
        ])->throwIfServerError();
    }
}

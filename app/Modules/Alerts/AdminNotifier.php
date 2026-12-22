<?php

namespace App\Modules\Alerts;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/** Tells the admins about trouble. Each key is sent once. */
final class AdminNotifier
{
    public function send(string $title, string $body, string $key): void
    {
        if (! Cache::add('admin-notice:'.$key, true, now()->addDays(2))) {
            return;
        }
        logger()->warning($title, ['body' => $body]);
        foreach (User::query()->whereNotNull('admin_role')->pluck('email') as $email) {
            rescue(fn () => Mail::raw($body, fn ($message) => $message->to($email)->subject($title)));
        }
    }
}

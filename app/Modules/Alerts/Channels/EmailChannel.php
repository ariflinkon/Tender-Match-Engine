<?php

namespace App\Modules\Alerts\Channels;

use App\Modules\Alerts\Models\AlertDelivery;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;

final class EmailChannel implements Channel
{
    public function send(AlertDelivery $delivery): void
    {
        $user = $delivery->user;
        Mail::send('mail.alert', ['delivery' => $delivery, 'locale' => $user->locale], fn (Message $message) => $message->to($user->email)->subject($delivery->title));
    }
}

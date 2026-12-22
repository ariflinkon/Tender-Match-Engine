<?php

namespace App\Modules\Alerts\Channels;

use App\Modules\Alerts\Models\AlertDelivery;
use LogicException;

/** Switched off in version 1, because each message costs money. */
final class SmsChannel implements Channel
{
    public function send(AlertDelivery $delivery): void
    {
        throw new LogicException('SMS is switched off.');
    }
}

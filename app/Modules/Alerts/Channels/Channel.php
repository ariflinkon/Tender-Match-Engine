<?php

namespace App\Modules\Alerts\Channels;

use App\Modules\Alerts\Models\AlertDelivery;

interface Channel
{
    /** Sends one alert, or throws when it could not be handed over. */
    public function send(AlertDelivery $delivery): void;
}

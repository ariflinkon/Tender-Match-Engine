<?php

namespace App\Modules\Alerts\Models;

use Illuminate\Database\Eloquent\Model;

class PushSubscription extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'endpoint' => 'encrypted',
            'auth_token' => 'encrypted',
        ];
    }
}

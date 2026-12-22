<?php

namespace App\Modules\Alerts\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramLink extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'code_expires_at' => 'datetime',
        ];
    }
}

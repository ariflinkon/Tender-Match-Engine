<?php

namespace App\Modules\Alerts\Models;

use Illuminate\Database\Eloquent\Model;

class AlertRule extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'channels' => 'array',
        ];
    }
}

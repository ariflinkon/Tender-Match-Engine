<?php

namespace App\Modules\Tenders\Models;

use Illuminate\Database\Eloquent\Model;

class TenderLot extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'security_amount' => 'decimal:2',
            'starts_on' => 'date:Y-m-d',
            'completes_on' => 'date:Y-m-d',
        ];
    }
}

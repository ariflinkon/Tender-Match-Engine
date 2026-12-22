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
            'starts_on' => 'date:Y-m-d',
            'completes_on' => 'date:Y-m-d',
        ];
    }
}

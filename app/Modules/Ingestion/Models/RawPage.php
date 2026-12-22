<?php

namespace App\Modules\Ingestion\Models;

use Illuminate\Database\Eloquent\Model;

class RawPage extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}

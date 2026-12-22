<?php

namespace App\Modules\Ingestion\Models;

use Illuminate\Database\Eloquent\Model;

class ParseFailure extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
        ];
    }
}

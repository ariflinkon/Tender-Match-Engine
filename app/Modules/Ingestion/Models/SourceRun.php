<?php

namespace App\Modules\Ingestion\Models;

use Illuminate\Database\Eloquent\Model;

class SourceRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'cursor' => 'array',
            'finished_at' => 'datetime',
        ];
    }
}

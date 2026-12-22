<?php

namespace App\Modules\Tenders\Models;

use Illuminate\Database\Eloquent\Model;

class WorkTypePhrase extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'negative' => 'boolean',
        ];
    }
}

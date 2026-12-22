<?php

namespace App\Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;

class TenderRequirement extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'confirmed' => 'boolean',
            'not_stated' => 'boolean',
            'value' => 'encrypted',
            'excerpt' => 'encrypted',
        ];
    }
}

<?php

namespace App\Modules\Matching\Models;

use Illuminate\Database\Eloquent\Model;

class RequirementCheck extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'min' => 'decimal:2',
            'max' => 'decimal:2',
            'have' => 'encrypted',
            'short' => 'encrypted',
        ];
    }
}

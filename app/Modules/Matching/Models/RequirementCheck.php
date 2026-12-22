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
            'have' => 'encrypted',
            'short' => 'encrypted',
        ];
    }
}

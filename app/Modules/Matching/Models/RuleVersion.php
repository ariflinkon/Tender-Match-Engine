<?php

namespace App\Modules\Matching\Models;

use Illuminate\Database\Eloquent\Model;

class RuleVersion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'weights' => 'array',
            'phrases' => 'array',
            'active' => 'boolean',
        ];
    }
}

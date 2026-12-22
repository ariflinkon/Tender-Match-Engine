<?php

namespace App\Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;

class StdTemplateVersion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'definition' => 'array',
        ];
    }
}

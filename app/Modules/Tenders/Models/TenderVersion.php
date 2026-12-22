<?php

namespace App\Modules\Tenders\Models;

use Illuminate\Database\Eloquent\Model;

class TenderVersion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
        ];
    }
}

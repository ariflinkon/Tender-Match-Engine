<?php

namespace App\Modules\Tenders\Models;

use Illuminate\Database\Eloquent\Model;

class TenderWorkType extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'from_category' => 'boolean',
        ];
    }
}

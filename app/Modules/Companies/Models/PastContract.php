<?php

namespace App\Modules\Companies\Models;

use App\Modules\Companies\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PastContract extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'jv_share' => 'decimal:2',
            'work_types' => 'array',
            'is_public' => 'boolean',
            'has_certificate' => 'boolean',
            'started_on' => 'date:Y-m-d',
            'completed_on' => 'date:Y-m-d',
        ];
    }
}

<?php

namespace App\Modules\Companies\Models;

use App\Modules\Companies\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class CompanyProfile extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'min_value' => 'decimal:2',
            'max_value' => 'decimal:2',
            'founded_on' => 'date:Y-m-d',
            'egp_expires_on' => 'date:Y-m-d',
            'trade_licence' => 'encrypted',
            'tin' => 'encrypted',
            'bin' => 'encrypted',
            'best_year_value' => 'encrypted',
            'has_enlistment' => 'boolean',
            'has_ongoing_work' => 'boolean',
            'debarred' => 'boolean',
            'in_litigation' => 'boolean',
            'districts' => 'array',
            'work_types' => 'array',
            'methods' => 'array',
        ];
    }
}

<?php

namespace App\Modules\Companies\Models;

use App\Modules\Companies\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class JvPartner extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'average_turnover' => 'encrypted',
            'liquid_assets' => 'encrypted',
            'best_year_value' => 'encrypted',
            'commitments_value' => 'encrypted',
        ];
    }
}

<?php

namespace App\Modules\Companies\Models;

use App\Modules\Companies\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class LiquidityItem extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'encrypted',
            'expires_on' => 'date:Y-m-d',
        ];
    }
}

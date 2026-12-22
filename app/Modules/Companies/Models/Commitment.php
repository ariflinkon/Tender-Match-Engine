<?php

namespace App\Modules\Companies\Models;

use App\Modules\Companies\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Commitment extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'contract_value' => 'decimal:2',
            'billed' => 'decimal:2',
            'expected_completion' => 'date:Y-m-d',
        ];
    }
}

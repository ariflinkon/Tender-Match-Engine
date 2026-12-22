<?php

namespace App\Modules\Pipeline\Models;

use App\Modules\Companies\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SavedFilter extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
        ];
    }
}

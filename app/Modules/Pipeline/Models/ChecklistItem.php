<?php

namespace App\Modules\Pipeline\Models;

use App\Modules\Companies\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ChecklistItem extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'due_on' => 'date:Y-m-d',
            'done_at' => 'datetime',
        ];
    }
}

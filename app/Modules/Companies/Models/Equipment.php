<?php

namespace App\Modules\Companies\Models;

use App\Modules\Companies\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Equipment extends Model
{
    use BelongsToCompany;

    protected $table = 'equipment';

    protected $guarded = ['id'];
}

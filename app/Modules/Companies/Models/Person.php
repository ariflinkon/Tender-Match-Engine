<?php

namespace App\Modules\Companies\Models;

use App\Modules\Companies\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Person extends Model
{
    use BelongsToCompany;

    protected $table = 'personnel';

    protected $guarded = ['id'];
}

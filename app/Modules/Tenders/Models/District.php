<?php

namespace App\Modules\Tenders\Models;

use Illuminate\Database\Eloquent\Model;

class District extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;
}

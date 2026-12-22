<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;

class UsageCounter extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];
}

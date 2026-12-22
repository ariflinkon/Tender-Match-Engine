<?php

namespace App\Modules\Admin\Models;

use Illuminate\Database\Eloquent\Model;

class ContentPage extends Model
{
    protected $guarded = ['id'];

    protected $primaryKey = 'slug';

    protected $keyType = 'string';

    public $incrementing = false;
}

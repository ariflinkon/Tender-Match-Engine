<?php

namespace App\Modules\Estimates\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenderEstimate extends Model
{
    protected $guarded = ['id'];

    public function package(): BelongsTo
    {
        return $this->belongsTo(AppPackage::class, 'app_package_id');
    }
}

<?php

namespace App\Modules\Licensing\Models;

use App\Modules\Companies\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LicenseLink extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'synced_until' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}

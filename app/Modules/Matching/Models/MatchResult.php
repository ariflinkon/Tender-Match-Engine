<?php

namespace App\Modules\Matching\Models;

use App\Modules\Companies\BelongsToCompany;
use App\Modules\Tenders\Models\Tender;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MatchResult extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'factors' => 'array',
            'reported_at' => 'datetime',
            'report_closed_at' => 'datetime',
        ];
    }

    public function checks(): HasMany
    {
        return $this->hasMany(RequirementCheck::class);
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }
}

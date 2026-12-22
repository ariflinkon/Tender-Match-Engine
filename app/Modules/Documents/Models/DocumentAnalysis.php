<?php

namespace App\Modules\Documents\Models;

use App\Modules\Companies\BelongsToCompany;
use App\Modules\Tenders\Models\Tender;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentAnalysis extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'result' => 'encrypted:array',
            'jv_allowed' => 'boolean',
            'confirmed_at' => 'datetime',
        ];
    }

    public function requirements(): HasMany
    {
        return $this->hasMany(TenderRequirement::class);
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }
}

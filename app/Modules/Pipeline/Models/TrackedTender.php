<?php

namespace App\Modules\Pipeline\Models;

use App\Models\User;
use App\Modules\Companies\BelongsToCompany;
use App\Modules\Tenders\Models\Tender;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrackedTender extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'security_deadline' => 'datetime',
        ];
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(PipelineNote::class);
    }

    public function checklist(): HasMany
    {
        return $this->hasMany(ChecklistItem::class);
    }
}

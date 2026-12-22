<?php

namespace App\Modules\Tenders\Models;

use App\Modules\Estimates\Models\TenderEstimate;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tender extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'document_price' => 'decimal:2',
            'security_amount' => 'decimal:2',
            'published_at' => 'datetime',
            'document_last_sale_at' => 'datetime',
            'meeting_at' => 'datetime',
            'closes_at' => 'datetime',
            'opens_at' => 'datetime',
            'security_last_at' => 'datetime',
            'detail_fetched_at' => 'datetime',
            'valid_until' => 'date:Y-m-d',
            'notice_figures' => 'array',
        ];
    }

    public function lots(): HasMany
    {
        return $this->hasMany(TenderLot::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(TenderVersion::class);
    }

    public function workTypes(): HasMany
    {
        return $this->hasMany(TenderWorkType::class);
    }

    public function estimate(): HasOne
    {
        return $this->hasOne(TenderEstimate::class);
    }

    public function procuringEntity(): BelongsTo
    {
        return $this->belongsTo(ProcuringEntity::class);
    }

    /** e-GP has longer names too, such as "Goods (Framework Agreement)" and "Physical Services". People see three groups. */
    public function group(): string
    {
        return match (true) {
            $this->nature === 'Works' => 'Works',
            str_starts_with($this->nature, 'Goods') => 'Goods',
            default => 'Services',
        };
    }

    #[Scope]
    protected function inGroup(Builder $query, string $group): void
    {
        match ($group) {
            'Services' => $query->where('nature', '!=', 'Works')->whereNotLike('nature', 'Goods%'),
            'Goods' => $query->whereLike('nature', 'Goods%'),
            default => $query->where('nature', $group),
        };
    }

    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where('status', 'Live')->where('closes_at', '>', now());
    }

    public function officialUrl(): ?string
    {
        return $this->source === 'egp' ? "https://www.eprocure.gov.bd/resources/common/ViewTender.jsp?id={$this->external_id}&h=t" : null;
    }
}

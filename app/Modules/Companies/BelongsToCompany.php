<?php

namespace App\Modules\Companies;

use App\Modules\Companies\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Keeps every query on a customer table inside the current company.
 * With no company set, queries return nothing. Background code must name its company with CurrentCompany::run().
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', fn (Builder $query) => $query->where(
            $query->getModel()->qualifyColumn('company_id'), app(CurrentCompany::class)->id() ?? 0,
        ));
        static::creating(function ($model): void {
            $model->company_id ??= app(CurrentCompany::class)->idOrFail();
        });
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}

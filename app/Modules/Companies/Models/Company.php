<?php

namespace App\Modules\Companies\Models;

use App\Models\User;
use App\Modules\Billing\Models\Subscription;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Company extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'trial_used_at' => 'datetime',
            'support_access_until' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    /** Company tables carry a global scope, so these relations drop it: the foreign key already limits them. */
    public function profile(): HasOne
    {
        return $this->hasOne(CompanyProfile::class)->withoutGlobalScopes();
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }
}

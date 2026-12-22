<?php

namespace App\Modules\Pipeline\Models;

use App\Models\User;
use App\Modules\Companies\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PipelineNote extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

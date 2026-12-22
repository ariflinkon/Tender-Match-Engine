<?php

namespace App\Modules\Tenders\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkType extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    public function phrases(): HasMany
    {
        return $this->hasMany(WorkTypePhrase::class, 'work_type_code');
    }
}

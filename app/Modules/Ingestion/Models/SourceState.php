<?php

namespace App\Modules\Ingestion\Models;

use Illuminate\Database\Eloquent\Model;

class SourceState extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'changed_at' => 'datetime',
            'last_success_at' => 'datetime',
            'last_request_at' => 'datetime',
            'retry_at' => 'datetime',
            'robots_checked_at' => 'datetime',
            'count_date' => 'date:Y-m-d',
        ];
    }

    protected $primaryKey = 'source';

    protected $keyType = 'string';

    public $incrementing = false;
}

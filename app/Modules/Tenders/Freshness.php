<?php

namespace App\Modules\Tenders;

use App\Modules\Ingestion\Models\SourceState;

/** Tells customers how old the tender data is. */
final class Freshness
{
    /** @return array{checked_at: ?string, stale: bool} */
    public function summary(): array
    {
        $checked = SourceState::query()->max('last_success_at');
        $time = $checked === null ? null : now()->parse($checked);

        return ['checked_at' => $time?->toIso8601String(), 'stale' => $time === null || $time->lt(now()->subHours(26))];
    }
}

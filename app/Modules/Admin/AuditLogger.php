<?php

namespace App\Modules\Admin;

use App\Modules\Admin\Models\AuditLog;
use App\Modules\Companies\CurrentCompany;

/** Append-only record of who did what. Nothing in the app edits or deletes these rows. */
final class AuditLogger
{
    /** @param array<string, mixed> $data never put secrets or financial figures here */
    public function record(string $event, array $data = [], ?int $userId = null, ?int $companyId = null): void
    {
        AuditLog::query()->create([
            'user_id' => $userId ?? auth()->id(),
            'company_id' => $companyId ?? app(CurrentCompany::class)->id(),
            'event' => $event,
            'data' => $data,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
            'created_at' => now(),
        ]);
    }
}

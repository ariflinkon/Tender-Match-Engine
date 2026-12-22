<?php

namespace App\Modules\Licensing;

use App\Modules\Companies\Models\Company;
use App\Modules\Licensing\Models\LicenseLink;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Mirrors a paid subscription to the licence server. A failure is recorded for the admin and never touches access. */
final class SyncLicense implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $companyId) {}

    public function handle(LicenseProvider $provider): void
    {
        $company = Company::query()->with('subscription')->find($this->companyId);
        $until = $company?->subscription?->ends_at;
        if ($until === null || $company->subscription->is_trial) {
            return;
        }
        $link = LicenseLink::query()->firstOrCreate(['company_id' => $company->id]);
        if (! $provider->isReady() || ($link->status === 'synced' && $link->synced_until?->equalTo($until))) {
            return;
        }
        try {
            $id = $provider->sync($company, $link->external_id, $until);
            $link->update(['external_id' => $id, 'synced_until' => $until, 'status' => 'synced', 'last_error' => null, 'attempts' => 0]);
        } catch (Throwable $error) {
            report($error);
            // The hourly reconciliation tries again.
            $link->update(['status' => 'failed', 'last_error' => mb_substr($error->getMessage(), 0, 250), 'attempts' => $link->attempts + 1]);
        }
    }

    /** Finds paid subscriptions the licence server does not show. */
    public static function reconcile(): void
    {
        Company::query()->whereHas('subscription', fn ($query) => $query->where('is_trial', false)->where('ends_at', '>', now()))->pluck('id')->each(fn (int $id) => self::dispatch($id));
    }
}

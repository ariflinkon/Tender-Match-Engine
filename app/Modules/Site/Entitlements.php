<?php

namespace App\Modules\Site;

use App\Models\User;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Companies\Models\Company;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Keeps what a customer bought on the main site in step with the plan of the company they own here. */
final class Entitlements
{
    /** Minutes an answer is trusted. Someone without a running plan may be back from paying, so that is asked sooner. */
    private const RUNNING = 15;

    private const NOT_RUNNING = 1;

    public function __construct(private MainSite $site) {}

    /** Asks again when the last answer is old. The last answer stays when the main site is silent. */
    public function refresh(User $user, bool $now = false): void
    {
        $minutes = ($user->access['active'] ?? false) ? self::RUNNING : self::NOT_RUNNING;
        if ($user->geckox_id === null || ! $this->site->ready() || (! $now && $user->access_checked_at?->gt(now()->subMinutes($minutes)))) {
            return;
        }
        // One question at a time, and a pause after a silent one, so pages stay quick.
        if (! Cache::add("access-question:{$user->id}", true, $now ? 5 : 60)) {
            return;
        }
        try {
            $answer = $this->site->access($user->geckox_id);
        } catch (Throwable $error) {
            logger()->warning('Access was not refreshed: '.$error->getMessage());

            return;
        }
        if (($answer['admin'] ?? null) === false && $user->admin_role !== null) {
            $user->forceFill(['admin_role' => null]);
        }
        $this->store($user, $answer['access']);
    }

    /** @param array<string, mixed>|null $access */
    public function store(User $user, ?array $access): void
    {
        $user->forceFill(['access' => $access, 'access_checked_at' => now()])->save();
        $company = $user->companies()->wherePivot('role', 'owner')->orderBy('companies.id')->first();
        if ($company !== null) {
            $this->apply($company, $access);
        }
    }

    /**
     * The first company an owner made carries the plan. Others are covered by it when the plan allows several.
     *
     * @param  array<string, mixed>|null  $access
     */
    public function apply(Company $company, ?array $access): void
    {
        $row = Subscription::query()->where('company_id', $company->id)->first();
        $plan = $access === null ? null : Plan::query()->where('code', $access['plan'])->value('id');
        if ($plan === null || $access['ends_at'] === null) {
            // Refunded, or never bought: whatever ran here ends now, without extra days.
            if ($row?->ends_at->gt($this->closed())) {
                $row->update(['ends_at' => $this->closed()]);
            }

            return;
        }
        $end = now()->setTimestamp((int) $access['ends_at']);
        if (! $access['active'] && $end->isFuture()) {
            $end = $row?->ends_at->lt($this->closed()) ? $row->ends_at : $this->closed();
        }
        Subscription::query()->updateOrCreate(['company_id' => $company->id], [
            'plan_id' => $plan, 'is_trial' => (bool) $access['trial'], 'starts_at' => now()->setTimestamp((int) ($access['starts_at'] ?? time())), 'ends_at' => $end,
        ]);
    }

    /** A plan that was stopped early gets no extra days. */
    private function closed(): CarbonInterface
    {
        return now()->subDays(config('tender.grace_days') + 1)->startOfDay();
    }

    /** Before the morning's matching and reminders, for people who have not opened the app. */
    public function refreshAll(int $seconds = 40): void
    {
        $until = now()->addSeconds($seconds);
        User::query()->whereNotNull('geckox_id')->whereNull('suspended_at')->where(fn ($query) => $query->whereNull('access_checked_at')->orWhere('access_checked_at', '<', now()->subHours(3)))
            ->orderBy('access_checked_at')->limit(500)->get()->takeUntil(fn (): bool => now()->gt($until))->each(fn (User $user) => $this->refresh($user, now: true));
    }
}

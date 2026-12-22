<?php

namespace App\Modules\Alerts;

use App\Modules\Billing\Models\Subscription;
use App\Modules\Companies\Models\CompanyDocument;
use App\Modules\Pipeline\Models\TrackedTender;

/** Date-driven reminders. Each has a key, so running this often sends nothing twice. */
final class Reminders
{
    public function __construct(private AlertCenter $alerts) {}

    public function documents(): void
    {
        $today = today('Asia/Dhaka');
        foreach ([60, 30, 15, 7] as $days) {
            CompanyDocument::query()->withoutGlobalScopes()->with('company')->whereDate('expires_on', $today->addDays($days)->toDateString())->each(
                fn (CompanyDocument $document) => $this->alerts->send($document->company, 'document_expiry', "{$document->id}:{$document->expires_on->toDateString()}:$days",
                    ['name' => $document->label ?? $document->type, 'days' => $days, 'date' => $document->expires_on->toDateString()], route('documents.index')),
            );
        }
    }

    /** Tracked tenders that close within three days, and again within one. */
    public function closings(): void
    {
        foreach ([72 => false, 24 => true] as $hours => $urgent) {
            TrackedTender::query()->withoutGlobalScopes()->with(['company', 'tender'])->whereIn('stage', ['new', 'reviewing', 'preparing'])
                ->whereHas('tender', fn ($query) => $query->open()->where('closes_at', '<', now()->addHours($hours)))->each(
                    fn (TrackedTender $item) => $this->alerts->send($item->company, 'closing', "{$item->tender_id}:{$item->tender->closes_at->timestamp}:$hours",
                        ['title' => $item->tender->title, 'closes' => $item->tender->closes_at->toIso8601String()], route('tenders.show', $item->tender_id), $urgent),
                );
        }
    }

    public function subscriptions(): void
    {
        foreach ([7, 3, 1] as $days) {
            Subscription::query()->with('company')->whereBetween('ends_at', [now()->addDays($days - 1), now()->addDays($days)])->each(
                fn (Subscription $subscription) => $this->alerts->send($subscription->company, 'billing', "{$subscription->ends_at->timestamp}:$days",
                    ['days' => $days, 'date' => $subscription->ends_at->toIso8601String()], route('billing.index')),
            );
        }
    }

    /** @param list<array{field: string, old: ?string, new: ?string}> $changes */
    public function amended(int $tenderId, string $title, int $version, array $changes): void
    {
        TrackedTender::query()->withoutGlobalScopes()->with('company')->where('tender_id', $tenderId)->each(function (TrackedTender $item) use ($tenderId, $title, $version, $changes): void {
            foreach ($item->company->users()->get() as $user) {
                $fields = implode(', ', array_map(fn (array $change): string => __('fields.'.$change['field'], [], $user->locale), $changes));
                $this->alerts->sendTo($user, $item->company, 'amendment', "$tenderId:$version", ['title' => $title, 'fields' => $fields], route('tenders.show', $tenderId));
            }
        });
    }
}

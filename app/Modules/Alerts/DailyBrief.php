<?php

namespace App\Modules\Alerts;

use App\Modules\Billing\Access;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyDocument;
use App\Modules\Matching\Models\MatchResult;
use App\Modules\Pipeline\Models\TrackedTender;
use App\Modules\Tenders\Models\Tender;
use App\Modules\Tenders\Models\TenderVersion;

/** The 07:00 message: best matches, closings, changes and expiring documents. */
final class DailyBrief
{
    public function __construct(private CurrentCompany $current, private AlertCenter $alerts, private Access $access) {}

    /** @return array{matches: list<array<string, mixed>>, closing: int, amended: int, expiring: int} */
    public function build(Company $company): array
    {
        return $this->current->run($company, function (): array {
            $open = Tender::query()->open()->select('id');
            $tracked = TrackedTender::query()->select('tender_id');

            return [
                'matches' => MatchResult::query()->with('tender:id,title,office,closes_at')->whereIn('tender_id', $open)->where('verdict', '!=', 'BLOCKED')->where('created_at', '>', now()->subDay())
                    ->orderByDesc('score')->orderBy('id')->limit(10)->get()
                    ->map(fn (MatchResult $match): array => ['title' => $match->tender->title, 'office' => $match->tender->office, 'verdict' => $match->verdict, 'closes_at' => $match->tender->closes_at->toIso8601String()])->all(),
                'closing' => Tender::query()->open()->whereIn('id', $tracked)->where('closes_at', '<', now()->addDays(3))->count(),
                'amended' => TenderVersion::query()->whereIn('tender_id', $tracked)->where('created_at', '>', now()->subDay())->distinct()->count('tender_id'),
                'expiring' => CompanyDocument::query()->whereBetween('expires_on', [today()->toDateString(), today()->addDays(30)->toDateString()])->count(),
            ];
        });
    }

    public function sendAll(): void
    {
        $day = now('Asia/Dhaka')->toDateString();
        Company::query()->whereNull('suspended_at')->with('subscription.plan.features')->chunkById(100, function ($companies) use ($day): void {
            foreach ($companies as $company) {
                if (! $this->access->canWrite($company)) {
                    continue;
                }
                $brief = $this->build($company);
                foreach ($company->users()->get() as $user) {
                    $lines = [];
                    foreach ($brief['matches'] as $index => $match) {
                        $lines[] = ($index + 1).'. '.$match['title'].' ('.__('verdicts.'.$match['verdict'], [], $user->locale).')';
                    }
                    $this->alerts->sendTo($user, $company, 'brief', $day, [
                        'count' => count($brief['matches']), 'closing' => $brief['closing'], 'amended' => $brief['amended'], 'expiring' => $brief['expiring'],
                        'list' => $lines === [] ? __('alerts.brief.none', [], $user->locale) : implode("\n", $lines),
                    ], route('dashboard'));
                }
            }
        });
    }
}

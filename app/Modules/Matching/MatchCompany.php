<?php

namespace App\Modules\Matching;

use App\Modules\Alerts\AlertCenter;
use App\Modules\Companies\Models\Company;
use App\Modules\Tenders\Models\Tender;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class MatchCompany implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $timeout = 40;

    public int $uniqueFor = 600;

    public function __construct(public int $companyId) {}

    public function uniqueId(): string
    {
        return (string) $this->companyId;
    }

    public function handle(Matcher $matcher, AlertCenter $alerts): void
    {
        $company = Company::query()->find($this->companyId);
        if ($company === null) {
            return;
        }
        foreach (Tender::query()->findMany(array_slice($matcher->matchCompany($company), 0, 20)) as $tender) {
            $alerts->send($company, 'match', "tender:{$tender->id}", ['title' => $tender->title, 'closes' => $tender->closes_at->toIso8601String()], route('tenders.show', $tender));
        }
    }
}

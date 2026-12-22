<?php

namespace App\Modules\Tenders;

use App\Modules\Matching\RuleBook;
use App\Modules\Tenders\Models\Tender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Applies a changed phrase list to open tenders, a few hundred per job. */
final class ReclassifyTenders implements ShouldQueue
{
    use Queueable;

    public int $timeout = 40;

    public function __construct(public int $afterId = 0) {}

    public function handle(TenderWriter $writer, RuleBook $rules): void
    {
        $rules->forget();
        $tenders = Tender::query()->open()->where('nature', 'Works')->where('id', '>', $this->afterId)->orderBy('id')->limit(300)->get();
        $tenders->each(fn (Tender $tender) => $writer->classify($tender));
        if ($tenders->count() === 300) {
            self::dispatch($tenders->last()->id);
        }
    }
}

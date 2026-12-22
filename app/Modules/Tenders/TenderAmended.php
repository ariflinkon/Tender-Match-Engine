<?php

namespace App\Modules\Tenders;

use App\Modules\Tenders\Models\Tender;
use Illuminate\Foundation\Events\Dispatchable;

final class TenderAmended
{
    use Dispatchable;

    /** @param list<array{field: string, old: ?string, new: ?string}> $changes */
    public function __construct(public Tender $tender, public int $version, public array $changes) {}
}

<?php

namespace App\Modules\Licensing;

use App\Modules\Companies\Models\Company;
use Carbon\CarbonInterface;

interface LicenseProvider
{
    public function isReady(): bool;

    /** Creates or renews the licence and returns its ID there. */
    public function sync(Company $company, ?string $externalId, CarbonInterface $validUntil): string;
}

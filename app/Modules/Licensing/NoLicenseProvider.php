<?php

namespace App\Modules\Licensing;

use App\Modules\Companies\Models\Company;
use Carbon\CarbonInterface;
use LogicException;

/** Used until the owner supplies the license.geckox.net contract. Links wait as "pending" and customers keep access. */
final class NoLicenseProvider implements LicenseProvider
{
    public function isReady(): bool
    {
        return false;
    }

    public function sync(Company $company, ?string $externalId, CarbonInterface $validUntil): string
    {
        throw new LogicException('The licence server is not connected.');
    }
}

<?php

namespace App\Modules\Companies;

use App\Modules\Companies\Models\Company;
use Closure;
use LogicException;

/** The company this request or job works for. */
final class CurrentCompany
{
    private ?Company $company = null;

    private bool $readOnly = false;

    public function set(?Company $company, bool $readOnly = false): void
    {
        $this->company = $company;
        $this->readOnly = $readOnly;
    }

    public function get(): ?Company
    {
        return $this->company;
    }

    public function id(): ?int
    {
        return $this->company?->id;
    }

    public function idOrFail(): int
    {
        return $this->id() ?? throw new LogicException('No current company is set.');
    }

    public function isReadOnly(): bool
    {
        return $this->readOnly;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function run(Company $company, Closure $work): mixed
    {
        [$previous, $readOnly] = [$this->company, $this->readOnly];
        $this->set($company);
        try {
            return $work();
        } finally {
            $this->set($previous, $readOnly);
        }
    }
}

<?php

namespace App\Modules\Companies;

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyDocument;

/** How much of the profile is filled in. */
final class Completeness
{
    public function __construct(private CurrentCompany $current) {}

    /** @return array{percent: int, sections: array<string, bool>} */
    public function of(Company $company): array
    {
        return $this->current->run($company, function () use ($company): array {
            $profile = $company->profile;
            $has = fn (string $section): bool => ProfileSections::MODELS[$section]::query()->exists();
            $sections = [
                'identity' => filled($profile?->business_type) && $profile->founded_on !== null,
                'preferences' => filled($profile?->work_types) && filled($profile->districts),
                'contracts' => $has('contracts'),
                'turnovers' => $has('turnovers'),
                'liquidity' => $has('liquidity'),
                'best_year' => $profile?->best_year_value !== null,
                'commitments' => $profile?->has_ongoing_work === false || $has('commitments'),
                'enlistments' => $profile?->has_enlistment === false || $has('enlistments'),
                'personnel' => $has('personnel'),
                'equipment' => $has('equipment'),
                'declarations' => $profile?->debarred !== null && $profile->in_litigation !== null,
                'documents' => CompanyDocument::query()->exists(),
            ];

            return ['percent' => (int) round(100 * count(array_filter($sections)) / count($sections)), 'sections' => $sections];
        });
    }
}

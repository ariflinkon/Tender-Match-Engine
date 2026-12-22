<?php

namespace App\Modules\Companies;

use App\Models\User;
use App\Modules\Admin\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Matching\MatchCompany;
use App\Modules\Site\Entitlements;
use Illuminate\Support\Facades\DB;

/** Makes a company and finds its first tenders. Three answers are enough: the name, the kinds of work and the districts. */
final class NewCompany
{
    public const RULES = [
        'work_types' => 'required|array|min:1|max:13', 'work_types.*' => 'exists:work_types,code', 'districts' => 'required|array|min:1|max:64', 'districts.*' => 'exists:districts,code',
    ];

    public function __construct(private Entitlements $entitlements, private AuditLogger $audit) {}

    /** The first company of an owner. Asked twice, it gives the one that is there. @param array{name: string, work_types: list<string>, districts: list<string>} $data */
    public function first(User $user, array $data): void
    {
        $company = DB::transaction(function () use ($user, $data): ?Company {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            if ($user->companies()->wherePivot('role', 'owner')->exists()) {
                return null;
            }
            $company = $this->make($user, $data);
            $this->entitlements->apply($company, $user->access);

            return $company;
        });
        if ($company !== null) {
            $this->opened($user, $company);
        }
    }

    /** One more company. The plan of the first one covers it. @param array{name: string, work_types: list<string>, districts: list<string>} $data */
    public function another(User $user, array $data): void
    {
        $this->opened($user, DB::transaction(fn (): Company => $this->make($user, $data)));
    }

    /** @param array{name: string, work_types: list<string>, districts: list<string>} $data */
    private function make(User $user, array $data): Company
    {
        $company = Company::query()->create(['name' => $data['name']]);
        $company->users()->attach($user, ['role' => 'owner']);
        $company->profile()->create(['work_types' => $data['work_types'], 'districts' => $data['districts']]);
        $user->update(['current_company_id' => $company->id]);

        return $company;
    }

    private function opened(User $user, Company $company): void
    {
        $this->audit->record('company.created', [], $user->id, $company->id);
        // Straight away, so the first page already shows matches.
        MatchCompany::dispatchSync($company->id);
    }
}

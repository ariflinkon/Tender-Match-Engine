<?php

namespace App\Modules\Companies;

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyDocument;
use App\Modules\Documents\Models\DocumentAnalysis;
use App\Modules\Pipeline\Models\TrackedTender;
use Illuminate\Support\Facades\DB;

/** Gives a company its own data, and removes it on request. */
final class ExportCompany
{
    private const TABLES = [
        'company_profiles', 'enlistments', 'past_contracts', 'turnovers', 'liquidity_items', 'commitments', 'personnel', 'equipment', 'jv_partners', 'company_documents', 'invitations',
        'match_results', 'document_analyses', 'tracked_tenders', 'saved_filters', 'alert_deliveries', 'license_links', 'usage_counters', 'subscriptions',
    ];

    public function __construct(private CurrentCompany $current) {}

    /** @return array<string, mixed> */
    public function run(Company $company): array
    {
        return $this->current->run($company, fn (): array => [
            'exported_at' => now()->toIso8601String(),
            'company' => $company->only(['name', 'name_en', 'created_at']),
            'profile' => $company->profile,
            ...array_map(fn (string $model) => $model::query()->get(), ProfileSections::MODELS),
            'documents' => CompanyDocument::query()->get(),
            'pipeline' => TrackedTender::query()->with(['tender:id,external_id,title', 'notes', 'checklist'])->get(),
            'analyses' => DocumentAnalysis::query()->with(['requirements', 'tender:id,external_id,title'])->get(),
        ]);
    }

    /** Clears everything the company entered. The empty row stays for its invoices and to keep one trial per company. */
    public function erase(Company $company): void
    {
        foreach (self::TABLES as $table) {
            DB::table($table)->where('company_id', $company->id)->delete();
        }
        $company->update(['name' => 'Deleted company', 'name_en' => null, 'suspended_at' => now()]);
    }
}

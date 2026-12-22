<?php

namespace App\Modules\Estimates;

use App\Modules\Estimates\Models\AppPackage;
use App\Modules\Estimates\Models\AppPlan;
use App\Modules\Estimates\Models\TenderEstimate;
use App\Modules\Ingestion\Sources\EgpPublicSource;
use App\Modules\Matching\Engine\Formulas;
use App\Modules\Tenders\Models\Tender;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/** Finds the official estimate of a tender in the annual procurement plan. */
final class EstimateResolver
{
    public function __construct(private EgpPublicSource $portal) {}

    /** @param bool $mayFetch false when only cached plans may be used */
    public function resolve(Tender $tender, bool $mayFetch = true): TenderEstimate
    {
        $security = $tender->security_amount === null ? null : BigDecimal::of($tender->security_amount);
        $found = $this->package($tender, $mayFetch);
        $values = match (true) {
            $found !== null => $this->fromPackage($found['package'], $found['confidence'], $security),
            $security !== null && $security->isPositive() => ['amount' => (string) Formulas::estimateLowerBound($security), 'confidence' => 'security_bound', 'app_package_id' => null, 'listed_cost' => null],
            default => ['amount' => null, 'confidence' => 'unknown', 'app_package_id' => null, 'listed_cost' => null],
        };

        return TenderEstimate::query()->updateOrCreate(['tender_id' => $tender->id], $values);
    }

    /** @return array<string, mixed> */
    private function fromPackage(AppPackage $package, string $confidence, ?BigDecimal $security): array
    {
        $amount = UnitResolver::resolve(BigDecimal::of($package->listed_cost), $security);

        return [
            'amount' => $amount === null ? null : (string) $amount,
            'confidence' => $amount === null ? 'unit_uncertain' : $confidence,
            'app_package_id' => $package->id,
            'listed_cost' => $package->listed_cost,
        ];
    }

    /** @return array{package: AppPackage, confidence: string}|null */
    private function package(Tender $tender, bool $mayFetch): ?array
    {
        if ($tender->app_id === null || $tender->package_no === null) {
            return null;
        }
        // A tender can be published in the year after its plan was made.
        $year = self::financialYear($tender->published_at ?? $tender->created_at);
        foreach ([$year, self::previous($year)] as $candidate) {
            $plan = AppPlan::query()->where(['app_id' => $tender->app_id, 'financial_year' => $candidate])->with('packages')->first();
            $isOld = $plan !== null && $plan->fetched_at->lt(now()->subDays(14));
            if ($mayFetch && ($plan === null || ($isOld && $this->match($tender, $plan) === null))) {
                $plan = $this->portal->fetchPlan($tender->app_id, $candidate);
            }
            $match = $plan === null ? null : $this->match($tender, $plan);
            if ($match !== null) {
                return $match;
            }
        }

        return null;
    }

    /** @return array{package: AppPackage, confidence: string}|null */
    private function match(Tender $tender, AppPlan $plan): ?array
    {
        $rows = $plan->packages->filter(fn (AppPackage $row): bool => blank($row->office) || blank($tender->office) || mb_strtolower($row->office) === mb_strtolower($tender->office));
        $found = PackageMatcher::find($tender->package_no, $tender->title, $rows->map(fn (AppPackage $row): array => [
            'id' => $row->id, 'package_no' => $row->package_no, 'description' => $row->description, 'cost' => $row->listed_cost, 'method' => (string) $row->method,
        ])->values()->all());

        return $found === null ? null : ['package' => $plan->packages->find($found['package']['id']), 'confidence' => $found['confidence']];
    }

    /** Bangladesh's financial year runs from July to June. */
    public static function financialYear(\DateTimeInterface $date): string
    {
        $local = CarbonImmutable::instance($date)->setTimezone('Asia/Dhaka');
        $start = $local->month >= 7 ? $local->year : $local->year - 1;

        return $start.'-'.($start + 1);
    }

    private static function previous(string $year): string
    {
        $start = (int) $year - 1;

        return $start.'-'.($start + 1);
    }
}

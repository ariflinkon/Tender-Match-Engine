<?php

namespace App\Modules\Tenders;

use App\Modules\Matching\Models\MatchResult;
use App\Modules\Matching\Models\RequirementCheck;
use App\Modules\Tenders\Models\Tender;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Tender data in the shape the pages use. */
final class TenderPresenter
{
    /** @return array<string, mixed> */
    public static function row(Tender $tender, ?MatchResult $match = null, bool $tracked = false): array
    {
        return [
            'id' => $tender->id, 'external_id' => $tender->external_id, 'title' => $tender->title, 'office' => $tender->office, 'district' => $tender->district_code, 'district_text' => $tender->district_text,
            'nature' => $tender->group(), 'method' => $tender->method, 'closes_at' => $tender->closes_at->toIso8601String(), 'published_at' => $tender->published_at?->toIso8601String(), 'live' => $tender->status === 'Live' && $tender->closes_at->isFuture(),
            'estimate' => $tender->estimate?->amount, 'estimate_confidence' => $tender->estimate->confidence ?? 'unknown', 'amendments' => $tender->amendment_no,
            'work_types' => $tender->workTypes->where('from_category', false)->pluck('work_type_code')->values(),
            'tracked' => $tracked, 'score' => $match?->score, 'verdict' => $match?->verdict, 'reason' => $match?->reason, 'gap' => $match === null ? null : self::biggestGap($match),
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(Tender $tender): array
    {
        return [
            ...self::row($tender),
            ...$tender->only(['reference', 'status', 'method_label', 'organisation', 'app_id', 'package_no', 'eligibility_excerpt', 'notice_figures', 'document_price', 'security_amount', 'duration_months']),
            ...collect(['document_last_sale_at', 'meeting_at', 'opens_at', 'security_last_at', 'detail_fetched_at'])->mapWithKeys(fn (string $field): array => [$field => $tender->{$field}?->toIso8601String()])->all(),
            'valid_until' => $tender->valid_until?->toDateString(),
            'source' => $tender->source,
            'official_url' => $tender->officialUrl(),
            'lots' => $tender->lots->map->only(['lot_no', 'title', 'location', 'security_amount', 'starts_on', 'completes_on']),
            'versions' => $tender->versions->sortByDesc('version')->values()->map(fn ($version): array => ['version' => $version->version, 'changes' => $version->changes, 'at' => $version->created_at->toIso8601String()]),
        ];
    }

    /** @return array<string, mixed> */
    public static function check(RequirementCheck $check): array
    {
        return $check->only(['key', 'clause', 'min', 'max', 'have', 'short', 'status', 'source', 'confidence']);
    }

    /** The failed check that is furthest from its requirement. */
    private static function biggestGap(MatchResult $match): ?array
    {
        $gap = $match->checks->where('status', 'below')->sortByDesc(
            fn (RequirementCheck $check): float => BigDecimal::of($check->short)->dividedBy(BigDecimal::max(1, $check->min), 4, RoundingMode::HalfUp)->toFloat(),
        )->first();

        return $gap === null ? null : self::check($gap);
    }
}

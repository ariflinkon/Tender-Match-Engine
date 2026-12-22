<?php

namespace App\Modules\Tenders;

use App\Modules\Matching\RuleBook;
use App\Modules\Tenders\Models\DistrictAlias;
use App\Modules\Tenders\Models\ProcuringEntity;
use App\Modules\Tenders\Models\Tender;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Saves tender facts, records what changed, and tells the rest of the app about amendments. */
final class TenderWriter
{
    /** Changes to these fields matter to a bidder. */
    private const WATCHED = [
        'status', 'title', 'method', 'package_no', 'closes_at', 'opens_at', 'document_last_sale_at', 'security_last_at', 'meeting_at',
        'document_price', 'security_amount', 'duration_months', 'valid_until', 'amendment_no',
    ];

    public function __construct(private RuleBook $rules) {}

    /**
     * List-level facts. Never overwrites what the notice itself said.
     *
     * @param  array<string, mixed>  $row
     */
    public function saveListRow(string $source, array $row): Tender
    {
        $tender = Tender::query()->firstOrNew(['source' => $source, 'external_id' => $row['external_id']]);
        if ($tender->detail_fetched_at === null) {
            $tender->fill(array_intersect_key($row, array_flip(['reference', 'status', 'nature', 'title', 'office', 'procurement_type', 'method', 'published_at', 'closes_at', 'amendment_no'])));
            $tender->save();
        }

        return $tender;
    }

    /** True when the list shows a closing time, status or amendment that the saved notice does not have. */
    public function looksStale(Tender $tender, array $row): bool
    {
        return $tender->detail_fetched_at === null || $tender->status !== $row['status'] || $row['amendment_no'] > $tender->amendment_no || ! $tender->closes_at->equalTo($row['closes_at']);
    }

    /** @param array<string, mixed> $notice */
    public function saveNotice(string $source, array $notice, int $parserVersion): Tender
    {
        return DB::transaction(function () use ($source, $notice, $parserVersion): Tender {
            $tender = Tender::query()->lockForUpdate()->firstOrNew(['source' => $source, 'external_id' => $notice['external_id']]);
            $isFirst = $tender->detail_fetched_at === null;
            $lots = $notice['lots'];
            $entity = $this->entity($notice);
            $facts = array_diff_key($notice, array_flip(['lots', 'ministry', 'division']));
            $hash = hash('sha256', json_encode([$facts, $lots], JSON_THROW_ON_ERROR));
            if (! $isFirst && $tender->content_hash === $hash) {
                $tender->update(['detail_fetched_at' => now(), 'parser_version' => $parserVersion]);

                return $tender;
            }
            $before = $tender->only(self::WATCHED);
            $tender->fill($facts);
            $tender->fill([
                'procuring_entity_id' => $entity?->id,
                'district_code' => $this->district($notice['district_text']),
                'content_hash' => $hash,
                'parser_version' => $parserVersion,
                'detail_fetched_at' => now(),
            ])->save();
            $tender->refresh();

            $tender->lots()->delete();
            foreach ($lots as $lot) {
                $tender->lots()->create($lot);
            }
            $this->classify($tender);

            $changes = $isFirst ? [] : $this->differences($before, $tender->only(self::WATCHED));
            if ($changes !== []) {
                $version = (int) $tender->versions()->max('version') + 1;
                $tender->versions()->create(['version' => $version, 'changes' => $changes]);
                DB::afterCommit(fn () => TenderAmended::dispatch($tender, $version, $changes));
            }

            return $tender;
        });
    }

    public function classify(Tender $tender): void
    {
        $classifier = $this->rules->classifier();
        $fromTitle = $tender->nature === 'Works' ? $classifier->classify($tender->title) : [];
        $fromCategory = $tender->nature === 'Works' ? array_diff_key($classifier->classify((string) $tender->category), $fromTitle) : [];
        $tender->workTypes()->delete();
        foreach ([[$fromTitle, false], [$fromCategory, true]] as [$types, $isCategory]) {
            foreach ($types as $code => $phrase) {
                $tender->workTypes()->create(['work_type_code' => $code, 'phrase' => $phrase, 'from_category' => $isCategory]);
            }
        }
    }

    private function entity(array $notice): ?ProcuringEntity
    {
        $names = ['ministry' => $notice['ministry'] ?? null, 'division' => $notice['division'] ?? null, 'organisation' => $notice['organisation'] ?? null, 'name' => $notice['office']];
        if (blank($names['name'])) {
            return null;
        }

        return ProcuringEntity::query()->firstOrCreate(['key_hash' => hash('sha256', mb_strtolower(implode('|', $names)))], $names);
    }

    private function district(?string $text): ?string
    {
        return $text === null ? null : DistrictAlias::query()->where('alias', mb_strtolower(trim($text)))->value('district_code');
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<array{field: string, old: ?string, new: ?string}>
     */
    private function differences(array $before, array $after): array
    {
        $plain = fn (mixed $value): ?string => $value instanceof CarbonInterface ? $value->toIso8601ZuluString() : ($value === null ? null : (string) $value);
        $changes = [];
        foreach (self::WATCHED as $field) {
            [$old, $new] = [$plain($before[$field]), $plain($after[$field])];
            if ($old !== $new) {
                $changes[] = ['field' => $field, 'old' => $old, 'new' => $new];
            }
        }

        return $changes;
    }
}

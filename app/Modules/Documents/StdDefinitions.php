<?php

namespace App\Modules\Documents;

/**
 * Where each requirement sits in each standard tender document. Clause numbers come from docs/std/clause-maps.md.
 * This is the first version only; admins edit later ones as data.
 */
final class StdDefinitions
{
    /** @return array<string, list<array{key: string, clause: string, type: string}>> */
    public static function fields(): array
    {
        $large = [
            ['key' => 'experience_years', 'clause' => '13.1(a)', 'type' => 'years'],
            ['key' => 'similar_count', 'clause' => '13.1(b)', 'type' => 'count'],
            ['key' => 'similar_contract', 'clause' => '13.1(b)', 'type' => 'money'],
            ['key' => 'turnover', 'clause' => '14.1(b)', 'type' => 'money'],
            ['key' => 'liquid_assets', 'clause' => '14.1(c)', 'type' => 'money'],
            ['key' => 'capacity', 'clause' => '14.1(d)', 'type' => 'money'],
            ['key' => 'personnel', 'clause' => '15.1', 'type' => 'list'],
            ['key' => 'equipment', 'clause' => '16.1', 'type' => 'list'],
        ];

        return [
            'e-PW3' => [...$large, ['key' => 'documents', 'clause' => '23.1(n)', 'type' => 'list']],
            'e-PW3A' => [...$large, ['key' => 'documents', 'clause' => '23.2(m)', 'type' => 'list']],
            'e-PW2A' => [
                ['key' => 'experience_years', 'clause' => '13.1(a)', 'type' => 'years'],
                ['key' => 'similar_count', 'clause' => '13.1(b)', 'type' => 'count'],
                ['key' => 'similar_contract', 'clause' => '13.1(b)', 'type' => 'money'],
                ['key' => 'turnover', 'clause' => '14.1(a)', 'type' => 'money'],
                ['key' => 'liquid_assets', 'clause' => '14.1(b)', 'type' => 'money'],
                ['key' => 'capacity', 'clause' => '14.1(c)', 'type' => 'money'],
                ['key' => 'personnel', 'clause' => '15.1', 'type' => 'list'],
                ['key' => 'equipment', 'clause' => '16.1', 'type' => 'list'],
                ['key' => 'documents', 'clause' => '23.1(j)', 'type' => 'list'],
            ],
            'e-PW2B' => [
                ['key' => 'enlistment', 'clause' => '5.1', 'type' => 'list'],
                ['key' => 'liquid_assets', 'clause' => '12.1', 'type' => 'money'],
                ['key' => 'personnel', 'clause' => '13.1', 'type' => 'list'],
                ['key' => 'equipment', 'clause' => '14.1', 'type' => 'list'],
            ],
        ];
    }
}

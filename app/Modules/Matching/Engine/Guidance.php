<?php

namespace App\Modules\Matching\Engine;

/**
 * Guidance ranges from the standard tender documents, one set per type.
 * Sources and doubts are in docs/std/clause-maps.md. Admins may store a newer version in std_templates.
 */
final class Guidance
{
    /** @return array<string, array<string, mixed>> */
    public static function defaults(): array
    {
        $jv = ['allowed' => true, 'lead' => '40', 'other' => '25', 'min_estimate' => null];

        return [
            'e-PW3' => [
                'similar_contract' => ['ITT 13.1(b)', '0.5', '0.8'], 'turnover' => ['ITT 14.1(b)', '1', '1.5'],
                'liquid_assets' => ['ITT 14.1(c)', '3', '4'], 'capacity' => ['ITT 14.1(d)', '0.7', '0.8'], 'jv' => $jv,
            ],
            'e-PW3A' => [
                'similar_contract' => ['ITT 13.1(b)', '0.5', '0.8'], 'turnover' => ['ITT 14.1(b)', '1', '1.5'],
                'liquid_assets' => ['ITT 14.1(c)', '3', '4'], 'capacity' => ['ITT 14.1(d)', '0.7', '0.8'], 'jv' => $jv,
            ],
            'e-PW2A' => [
                // The document prints two turnover ranges, 0.4 to 0.75 and 1 to 1.5. The wide range avoids a false answer.
                'similar_contract' => ['ITT 13.1(b)', '0.5', '0.8'], 'turnover' => ['ITT 14.1(a)', '0.4', '1.5'],
                'liquid_assets' => ['ITT 14.1(b)', '2', '3'], 'capacity' => ['ITT 14.1(c)', '0.6', '0.75'],
                'jv' => ['min_estimate' => '30000000'] + $jv,
            ],
            'e-PW2B' => [
                'liquid_assets' => ['ITT 12.1', '2', '3'], 'jv' => ['allowed' => false] + $jv,
            ],
        ];
    }
}

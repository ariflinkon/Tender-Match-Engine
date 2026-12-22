<?php

namespace App\Modules\Companies;

use App\Modules\Companies\Models\Commitment;
use App\Modules\Companies\Models\Enlistment;
use App\Modules\Companies\Models\Equipment;
use App\Modules\Companies\Models\JvPartner;
use App\Modules\Companies\Models\LiquidityItem;
use App\Modules\Companies\Models\PastContract;
use App\Modules\Companies\Models\Person;
use App\Modules\Companies\Models\Turnover;
use App\Support\Money;
use Illuminate\Validation\Rule;

/** The list parts of a company profile: which model each uses, its rules, and which fields are money. */
final class ProfileSections
{
    public const MODELS = [
        'enlistments' => Enlistment::class, 'contracts' => PastContract::class, 'turnovers' => Turnover::class, 'liquidity' => LiquidityItem::class,
        'commitments' => Commitment::class, 'personnel' => Person::class, 'equipment' => Equipment::class, 'partners' => JvPartner::class,
    ];

    /** @return array<string, mixed> */
    public static function rules(string $section): array
    {
        $money = ['required', new MoneyInput];
        $optionalMoney = ['nullable', new MoneyInput];

        return match ($section) {
            'enlistments' => ['organisation' => 'required|string|max:250', 'class' => 'nullable|string|max:60', 'category' => 'nullable|string|max:120', 'valid_until' => 'nullable|date_format:Y-m-d'],
            'contracts' => [
                'title' => 'required|string|max:500', 'work_types' => 'array|max:13', 'work_types.*' => 'exists:work_types,code', 'client' => 'nullable|string|max:250', 'is_public' => 'required|boolean',
                'value' => $money, 'role' => ['required', Rule::in(['prime', 'jv', 'sub'])], 'jv_share' => 'nullable|required_if:role,jv|numeric|between:1,100',
                'started_on' => 'nullable|date_format:Y-m-d', 'completed_on' => 'required|date_format:Y-m-d|before_or_equal:today', 'has_certificate' => 'required|boolean', 'egp_tender_id' => 'nullable|digits_between:1,20',
            ],
            'turnovers' => ['financial_year' => ['required', 'regex:/^20\d{2}-20\d{2}$/'], 'public_amount' => $money, 'total_amount' => $optionalMoney],
            'liquidity' => ['kind' => ['required', Rule::in(['cash', 'working_capital', 'credit_line'])], 'amount' => $money, 'bank' => 'nullable|string|max:250', 'expires_on' => 'nullable|date_format:Y-m-d'],
            'commitments' => ['title' => 'required|string|max:500', 'contract_value' => $money, 'billed' => $optionalMoney, 'expected_completion' => 'required|date_format:Y-m-d'],
            'personnel' => ['position' => 'required|string|max:250', 'quantity' => 'required|integer|between:1,500', 'total_years' => 'required|integer|between:0,60', 'similar_years' => 'required|integer|between:0,60|lte:total_years'],
            'equipment' => ['type' => 'required|string|max:250', 'quantity' => 'required|integer|between:1,1000', 'ownership' => ['required', Rule::in(['owned', 'leased'])]],
            'partners' => ['name' => 'required|string|max:250', 'average_turnover' => $optionalMoney, 'liquid_assets' => $optionalMoney, 'best_year_value' => $optionalMoney, 'commitments_value' => $optionalMoney, 'experience_years' => 'nullable|integer|between:0,100'],
        };
    }

    /**
     * Turns accepted money text into plain decimals.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    public static function clean(array $data, array $rules): array
    {
        foreach ($rules as $field => $rule) {
            if (is_array($rule) && end($rule) instanceof MoneyInput && array_key_exists($field, $data)) {
                $data[$field] = $data[$field] === null || $data[$field] === '' ? null : (string) Money::parse((string) $data[$field]);
            }
        }
        if (array_key_exists('billed', $data)) {
            $data['billed'] ??= 0;
        }

        return $data;
    }
}

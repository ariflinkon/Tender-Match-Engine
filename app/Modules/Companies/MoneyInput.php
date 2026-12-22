<?php

namespace App\Modules\Companies;

use App\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Accepts "2.5 কোটি", "২৫০ লাখ" or "25000000". */
final class MoneyInput implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $amount = is_scalar($value) ? Money::parse((string) $value) : null;
        if ($amount === null || $amount->isGreaterThan('999999999999999')) {
            $fail(__('app.money_unreadable'));
        }
    }
}

<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Modules\Billing\Trials;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $input['phone'] = Trials::phone($input['phone'] ?? null);
        Validator::make($input, [
            ...$this->profileRules(),
            'phone' => ['required', 'string'],
            'password' => $this->passwordRules(),
        ], ['phone.required' => __('app.phone_invalid')])->validate();

        $locale = session('locale', 'bn');

        return User::create([
            'name' => $input['name'],
            'email' => Str::lower($input['email']),
            'phone' => $input['phone'],
            'password' => $input['password'],
            'locale' => $locale,
            'digits' => session('digits', $locale),
        ]);
    }
}

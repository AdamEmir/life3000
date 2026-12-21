<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use DateTimeZone;
use Illuminate\Support\Facades\Validator;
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
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        // The zone comes from a hidden browser field: an unknown name must never block sign-up,
        // so it falls back to the column default (Asia/Kuala_Lumpur). Legacy names (Asia/Calcutta) are valid.
        $timezone = $input['timezone'] ?? null;
        $validTimezone = is_string($timezone)
            && in_array($timezone, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true);

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            // SetLocale already resolved the guest's language from the (validated) locale cookie.
            'locale' => app()->getLocale(),
            ...($validTimezone ? ['timezone' => $timezone] : []),
        ]);
    }
}

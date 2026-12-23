<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Support\TimeZoneName;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/**
 * Fortify's registration action: validates the sign-up form and creates the user.
 *
 * The new account takes the language already resolved by SetLocale and, when the browser sent a known
 * zone, its canonical IANA time zone.
 */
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

        // The zone comes from a hidden browser field: an unknown name must never block sign-up, so it falls back
        // to the column default (Asia/Kuala_Lumpur). Legacy names (Asia/Calcutta) are stored as the current one.
        $timezone = is_string($input['timezone'] ?? null) ? TimeZoneName::canonical($input['timezone']) : null;

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            // SetLocale already resolved the guest's language from the (validated) locale cookie.
            'locale' => app()->getLocale(),
            ...($timezone !== null ? ['timezone' => $timezone] : []),
        ]);
    }
}

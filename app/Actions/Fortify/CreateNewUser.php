<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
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
            'timezone' => ['nullable', 'timezone:all'],
        ])->validate();

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            // SetLocale already resolved the guest's language from the (validated) locale cookie.
            'locale' => app()->getLocale(),
            // A missing zone falls back to the column default (Asia/Kuala_Lumpur).
            ...(isset($input['timezone']) ? ['timezone' => $input['timezone']] : []),
        ]);
    }
}

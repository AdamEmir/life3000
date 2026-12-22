<?php

namespace App\Modules\Vehicles\Rules;

use App\Models\User;
use App\Modules\Vehicles\Models\ServiceType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A new custom service type's name must not match, ignoring case, any type the user can already pick: a catalogue
 * name in English or in the current language, or one of the user's own types. Otherwise the picker shows it twice.
 */
class UniqueServiceTypeName implements ValidationRule
{
    /**
     * @param  User  $user  The user adding the type
     */
    public function __construct(private readonly User $user) {}

    /**
     * Fail when the trimmed, lower-cased name is already taken.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $name = mb_strtolower(trim($value));
        $taken = ServiceType::visibleTo($this->user)->get(['user_id', 'name'])
            ->contains(fn (ServiceType $type) => in_array($name, [mb_strtolower($type->name), mb_strtolower($type->displayName())], true));

        if ($taken) {
            $fail(__('This service is already in the list.'));
        }
    }
}

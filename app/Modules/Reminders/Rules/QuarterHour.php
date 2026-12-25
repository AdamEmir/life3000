<?php

namespace App\Modules\Reminders\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An 'HH:MM' time whose minutes are 00, 15, 30 or 45.
 */
final class QuarterHour implements ValidationRule
{
    /**
     * Fail unless the minutes are on the quarter hour.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! in_array(substr($value, 3, 2), ['00', '15', '30', '45'], true)) {
            $fail(__('Choose a time on the quarter hour (:00, :15, :30 or :45).'));
        }
    }
}

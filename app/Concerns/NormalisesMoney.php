<?php

namespace App\Concerns;

use App\Support\NumberInput;

/**
 * Lets a FormRequest accept ringgit amounts as people type them ("RM 1,250.50", "180,50").
 */
trait NormalisesMoney
{
    /**
     * Normalise each given top-level string input.
     *
     * @param  list<string>  $fields
     */
    protected function normaliseMoney(array $fields): void
    {
        foreach ($fields as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => self::money($this->input($field))]);
            }
        }
    }

    /**
     * Drop an "RM" prefix and spaces, then read the rest with NumberInput::decimal() ("1,250.50" as thousands,
     * "180,50" as a decimal comma; extra decimal places are kept for the decimal rule to refuse).
     */
    protected static function money(string $value): string
    {
        return NumberInput::decimal((string) preg_replace(['/^\s*rm/iu', '/\s+/u'], '', $value));
    }
}

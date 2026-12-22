<?php

namespace App\Concerns;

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
     * Drop an "RM" prefix and spaces; then read "1,250.50" as thousands and "180,50" as a decimal comma.
     *
     * Thousands keep any decimals ("1,250.505" → "1250.505"), so the decimal rule, not the numeric one, refuses
     * extra places. Anything else is returned as typed for the numeric rule to judge.
     */
    protected static function money(string $value): string
    {
        $value = (string) preg_replace(['/^\s*rm/iu', '/\s+/u'], '', $value);

        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $value) === 1) {
            return str_replace(',', '', $value);
        }

        if (preg_match('/^\d+,\d{1,2}$/', $value) === 1) {
            return str_replace(',', '.', $value);
        }

        return $value;
    }
}

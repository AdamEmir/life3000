<?php

namespace App\Concerns;

/**
 * Lets a FormRequest accept a decimal comma ("72,5") in numeric inputs.
 */
trait NormalisesDecimalComma
{
    /**
     * Replace the comma with a dot in each of the given string inputs.
     *
     * @param  list<string>  $fields
     */
    protected function normaliseDecimalComma(array $fields): void
    {
        foreach ($fields as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => str_replace(',', '.', $this->input($field))]);
            }
        }
    }
}

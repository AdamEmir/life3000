<?php

namespace App\Concerns;

use App\Support\NumberInput;

/**
 * Lets a FormRequest accept thousands separators in whole numbers ("45,000", "45.000", "45 000").
 */
trait NormalisesInteger
{
    /**
     * Trim each given string input and drop its separators when it is grouped in thousands (NumberInput::integer).
     *
     * @param  list<string>  $fields
     */
    protected function normaliseInteger(array $fields): void
    {
        foreach ($fields as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $this->merge([$field => NumberInput::integer($value)]);
            }
        }
    }
}

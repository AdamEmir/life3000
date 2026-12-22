<?php

namespace App\Concerns;

/**
 * Lets a FormRequest accept thousands separators in whole numbers ("45,000", "45.000", "45 000").
 */
trait NormalisesInteger
{
    /**
     * Trim each given string input and drop its separators when it is grouped in thousands.
     *
     * Only a strict grouping (1–3 digits, then groups of exactly 3) is rewritten, so "45.5" stays as typed and is
     * refused by the integer rule instead of silently becoming 455.
     *
     * @param  list<string>  $fields
     */
    protected function normaliseInteger(array $fields): void
    {
        foreach ($fields as $field) {
            $value = $this->input($field);
            if (! is_string($value)) {
                continue;
            }

            $value = trim($value);
            if (preg_match('/^\d{1,3}([.,\s]\d{3})+$/u', $value) === 1) {
                $value = (string) preg_replace('/[.,\s]/u', '', $value);
            }

            $this->merge([$field => $value]);
        }
    }
}

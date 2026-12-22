<?php

namespace App\Support;

/**
 * Reads numbers as people type them, before the validation rules judge them.
 *
 * Framework-free and static, so form requests can use it on top-level and nested inputs alike.
 */
final class NumberInput
{
    /**
     * Trim a whole number and drop its separators when it is grouped in thousands ("45,000", "45.000", "45 000").
     *
     * Only a strict grouping (1–3 digits, not starting with 0, then groups of exactly 3) is rewritten, so "45.5" stays as typed and is
     * refused by the integer rule instead of silently becoming 455.
     */
    public static function integer(string $value): string
    {
        $value = trim($value);

        if (preg_match('/^[1-9]\d{0,2}([.,\s]\d{3})+$/u', $value) === 1) {
            return (string) preg_replace('/[.,\s]/u', '', $value);
        }

        return $value;
    }

    /**
     * Trim a decimal; read "1,250.50" as thousands and "180,50" as a decimal comma.
     *
     * Thousands keep any decimals ("1,250.505" → "1250.505"), so a decimal rule, not the numeric one, refuses
     * extra places. Anything else is returned as typed for the numeric rule to judge.
     */
    public static function decimal(string $value): string
    {
        $value = trim($value);

        if (preg_match('/^[1-9]\d{0,2}(,\d{3})+(\.\d+)?$/', $value) === 1) {
            return str_replace(',', '', $value);
        }

        if (preg_match('/^\d+,\d{1,2}$/', $value) === 1) {
            return str_replace(',', '.', $value);
        }

        return $value;
    }
}

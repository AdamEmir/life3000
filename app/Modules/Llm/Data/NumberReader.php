<?php

namespace App\Modules\Llm\Data;

use App\Support\NumberInput;

/**
 * Reads a number out of a model answer, which may be a number or text such as "RM 185.00" or "620 kcal".
 */
final class NumberReader
{
    /**
     * The number, or null when the value holds none.
     *
     * Numbers pass as they are; text loses a trailing unit word and a leading "RM", then is read as a decimal.
     */
    public static function read(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return self::finite((float) $value);
        }

        if (! is_string($value)) {
            return null;
        }

        $text = trim($value);
        $text = trim((string) preg_replace('/[^\d.,\s-]+$/u', '', $text));
        $text = trim((string) preg_replace('/^RM/iu', '', $text));
        $text = NumberInput::decimal($text);

        return is_numeric($text) ? self::finite((float) $text) : null;
    }

    /**
     * The number, or null for INF and NaN.
     */
    private static function finite(float $number): ?float
    {
        return is_finite($number) ? $number : null;
    }

    /**
     * Collapse whitespace runs, trim, and cut to a length; null for anything but non-empty text.
     */
    public static function text(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', $value));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}

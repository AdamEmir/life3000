<?php

namespace App\Modules\Llm\Data;

/**
 * Turns model text into plain text: markdown markers removed, whitespace tidied and cut to length.
 *
 * Never builds markup: anything that looks like HTML stays as text (the page escapes it).
 */
final class PlainText
{
    /** How far back from the cut a space may be to end the text on a whole word. */
    private const int WORD_BACK = 30;

    /**
     * One line of text: markdown markers removed, all whitespace collapsed to one space, cut to $max characters.
     *
     * @return string|null Null for a non-string or for nothing left
     */
    public static function line(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', self::unmark($value)));

        return $text === '' ? null : self::cut($text, $max);
    }

    /**
     * Paragraphs of text: each line cleaned like line(), "* ", "• " and "· " bullets made "- ", line breaks kept
     * (at most one empty line in a row), cut to $max characters.
     *
     * @return string|null Null for a non-string or for nothing left
     */
    public static function block(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $lines = [];
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $value)) as $line) {
            $line = trim((string) preg_replace('/[^\S\n]+/u', ' ', $line));
            $line = (string) preg_replace('/^[*•·] /u', '- ', $line);
            $lines[] = trim((string) preg_replace('/ {2,}/', ' ', self::unmark($line)));
        }

        $text = trim((string) preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)));

        return $text === '' ? null : self::cut($text, $max);
    }

    /**
     * Remove bold / italic markers (** and __), backticks and leading heading #s.
     */
    private static function unmark(string $text): string
    {
        $text = str_replace(['**', '__', '`'], '', $text);

        return (string) preg_replace('/^\s*#+\s*/um', '', $text);
    }

    /**
     * Cut text longer than $max to $max − 1 characters, back to a space near the end when there is one, plus "…".
     */
    private static function cut(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        $cut = mb_substr($text, 0, $max - 1);
        $space = max((int) mb_strrpos($cut, ' '), (int) mb_strrpos($cut, "\n"));

        if ($space > 0 && $space >= mb_strlen($cut) - self::WORD_BACK) {
            $cut = mb_substr($cut, 0, $space);
        }

        return rtrim($cut).'…';
    }
}

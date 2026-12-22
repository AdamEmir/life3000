<?php

namespace App\Modules\Llm\Data;

/**
 * Turns model text into plain text: markdown markers removed, whitespace tidied and cut to length.
 *
 * Never builds markup: anything that looks like HTML stays as text (the page escapes it). Control characters (a NUL
 * would fail the database write), zero-width and bidi control characters are removed; the zero-width joiner stays,
 * as emoji need it. A cut never splits a character, nor an emoji or other grapheme when the intl extension is loaded.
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

        $text = trim((string) preg_replace('/\s+/u', ' ', self::unmark(self::newlines($value))));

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
        foreach (explode("\n", self::newlines($value)) as $line) {
            $line = trim((string) preg_replace('/[^\S\n]+/u', ' ', $line));
            $line = (string) preg_replace('/^[*•·] /u', '- ', $line);
            $lines[] = trim((string) preg_replace('/ {2,}/', ' ', self::unmark($line)));
        }

        $text = trim((string) preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)));

        return $text === '' ? null : self::cut($text, $max);
    }

    /**
     * Windows and old Mac line breaks as \n.
     */
    private static function newlines(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    /**
     * Remove control characters but \n and \t, zero-width and bidi control characters, bold / italic markers
     * (** and __), backticks and leading heading #s; a no-break space becomes a space.
     */
    private static function unmark(string $text): string
    {
        $text = (string) preg_replace('/[^\P{Cc}\n\t]|[\x{200B}\x{FEFF}\x{2060}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $text);
        $text = str_replace(["\u{00A0}", '**', '__', '`'], [' ', '', '', ''], $text);

        return (string) preg_replace('/^\s*#+\s*/um', '', $text);
    }

    /**
     * Cut text longer than $max characters to at most $max − 1, back to a space near the end when there is one,
     * plus "…".
     *
     * Lengths are counted in characters (code points), as the database counts them; with intl the cut keeps whole
     * graphemes only, so an emoji is never left with a dangling joiner.
     */
    private static function cut(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        $cut = function_exists('grapheme_extract')
            ? (string) grapheme_extract($text, $max - 1, GRAPHEME_EXTR_MAXCHARS)
            : '';
        if ($cut === '') {
            $cut = mb_substr($text, 0, $max - 1);
        }

        $space = max((int) mb_strrpos($cut, ' '), (int) mb_strrpos($cut, "\n"));

        if ($space > 0 && $space >= mb_strlen($cut) - self::WORD_BACK) {
            $cut = mb_substr($cut, 0, $space);
        }

        return rtrim($cut).'…';
    }
}

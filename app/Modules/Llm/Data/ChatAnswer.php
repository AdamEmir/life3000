<?php

namespace App\Modules\Llm\Data;

/**
 * The model's answer to a chat question, as plain text with paragraphs and "- " list lines.
 */
final readonly class ChatAnswer
{
    public const TEXT_MAX = 4000;

    /** Keys the answer may come under, the asked-for one first. */
    private const KEYS = ['answer', 'response', 'text', 'content'];

    /**
     * @param  string  $text  The answer, at most 4,000 characters
     */
    public function __construct(public string $text) {}

    /**
     * Read the first string among answer, response, text and content; null when there is none or it is empty.
     *
     * @param  array<mixed>  $json
     */
    public static function fromModelJson(array $json): ?self
    {
        foreach (self::KEYS as $key) {
            if (is_string($json[$key] ?? null)) {
                $text = PlainText::block($json[$key], self::TEXT_MAX);

                return $text === null ? null : new self($text);
            }
        }

        return null;
    }
}

<?php

namespace App\Modules\Llm\Data;

/**
 * The text of a weekly insight as the model wrote it, cleaned to plain text and cut to length.
 */
final readonly class WeeklyInsightBody
{
    public const AREAS = ['food', 'weight', 'car', 'general'];

    public const HEADLINE_MAX = 120;

    public const OBSERVATION_MAX = 280;

    public const SUGGESTION_MAX = 200;

    public const MAX_OBSERVATIONS = 4;

    /**
     * @param  string  $headline  One sentence on the week, at most 120 characters
     * @param  list<array{area: string, text: string}>  $observations  1 to 4, each about one of AREAS, at most 280 characters
     * @param  string|null  $suggestion  One thing to try next week, at most 200 characters
     */
    public function __construct(
        public string $headline,
        public array $observations,
        public ?string $suggestion,
    ) {}

    /**
     * Read the model's answer; null when it has no headline or no usable observation.
     *
     * An unknown area becomes general, an observation without text is dropped, and only the first 4 are kept.
     *
     * @param  array<mixed>  $json
     */
    public static function fromModelJson(array $json): ?self
    {
        $headline = PlainText::line($json['headline'] ?? null, self::HEADLINE_MAX);
        $entries = is_array($json['observations'] ?? null) ? $json['observations'] : [];

        $observations = [];
        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $text = PlainText::line($entry['text'] ?? null, self::OBSERVATION_MAX);
            if ($text === null) {
                continue;
            }

            $area = is_string($entry['area'] ?? null) ? mb_strtolower(trim($entry['area'])) : '';
            $observations[] = ['area' => in_array($area, self::AREAS, true) ? $area : 'general', 'text' => $text];
        }

        if ($headline === null || $observations === []) {
            return null;
        }

        return new self(
            $headline,
            array_slice($observations, 0, self::MAX_OBSERVATIONS),
            PlainText::line($json['suggestion'] ?? null, self::SUGGESTION_MAX),
        );
    }

    /**
     * The insight as stored and sent to the page.
     *
     * @return array{headline: string, observations: list<array{area: string, text: string}>, suggestion: ?string}
     */
    public function toArray(): array
    {
        return [
            'headline' => $this->headline,
            'observations' => $this->observations,
            'suggestion' => $this->suggestion,
        ];
    }
}

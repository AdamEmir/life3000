<?php

namespace App\Modules\Insights\Data;

use App\Modules\Insights\Models\Insight;

/**
 * A weekly insight as sent to the Insights page. The text is the model's, stored cleaned; the page shows it as text.
 */
final readonly class InsightData
{
    /**
     * @param  string  $periodStart  Y-m-d of the Monday the week starts on
     * @param  string  $periodEnd  Y-m-d of the Sunday it ends on
     * @param  string  $status  pending, ready or failed
     * @param  string|null  $headline  null unless ready
     * @param  list<array{area: string, text: string}>  $observations  [] unless ready
     * @param  string|null  $suggestion  null unless ready
     */
    public function __construct(
        public int $id,
        public string $periodStart,
        public string $periodEnd,
        public string $status,
        public ?string $headline,
        public array $observations,
        public ?string $suggestion,
    ) {}

    /**
     * Build from an insight, reading its body defensively: a missing or malformed part is null, a malformed
     * observation is left out.
     */
    public static function fromInsight(Insight $insight): self
    {
        $body = is_array($insight->body) ? $insight->body : [];

        $observations = [];
        foreach (is_array($body['observations'] ?? null) ? $body['observations'] : [] as $observation) {
            if (is_array($observation) && is_string($observation['area'] ?? null) && is_string($observation['text'] ?? null)) {
                $observations[] = ['area' => $observation['area'], 'text' => $observation['text']];
            }
        }

        return new self(
            id: $insight->id,
            periodStart: $insight->period_start->toDateString(),
            periodEnd: $insight->period_end->toDateString(),
            status: $insight->status->value,
            headline: is_string($body['headline'] ?? null) ? $body['headline'] : null,
            observations: $observations,
            suggestion: is_string($body['suggestion'] ?? null) ? $body['suggestion'] : null,
        );
    }
}

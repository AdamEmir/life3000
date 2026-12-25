<?php

namespace App\Modules\Insights\Data;

use JsonSerializable;

/**
 * The body-measurement part of the weekly summary: numbers per site and the waist-to-height ratio, never notes.
 */
final readonly class SummaryMeasurements implements JsonSerializable
{
    /**
     * @param  list<SummarySite>  $sites  Only the sites with a value in the last five weeks
     * @param  float|null  $waistToHeight  Latest waist divided by profile height, 2 decimals; null without either
     */
    public function __construct(
        public array $sites,
        public ?float $waistToHeight,
    ) {}

    /**
     * The prompt shape: snake_case keys.
     *
     * @return array{sites: list<SummarySite>, waist_to_height: float|null}
     */
    public function jsonSerialize(): array
    {
        return [
            'sites' => $this->sites,
            'waist_to_height' => $this->waistToHeight,
        ];
    }
}

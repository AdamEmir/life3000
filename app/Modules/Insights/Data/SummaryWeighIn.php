<?php

namespace App\Modules\Insights\Data;

use JsonSerializable;

/**
 * One logged weight in a summary.
 */
final readonly class SummaryWeighIn implements JsonSerializable
{
    /**
     * @param  string  $date  Y-m-d
     * @param  float  $kg  Weight in kg
     */
    public function __construct(
        public string $date,
        public float $kg,
    ) {}

    /**
     * The prompt shape.
     *
     * @return array{date: string, kg: float}
     */
    public function jsonSerialize(): array
    {
        return ['date' => $this->date, 'kg' => $this->kg];
    }
}

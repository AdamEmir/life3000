<?php

namespace App\Modules\Weight\Data;

use App\Modules\Weight\Models\WeightEntry;

/**
 * The user's most recent weight, as sent to the Vue pages.
 */
final readonly class LatestWeight
{
    /**
     * @param  string  $date  Y-m-d of the measurement
     * @param  float  $weightKg  Weight in kilograms
     */
    public function __construct(
        public string $date,
        public float $weightKg,
    ) {}

    /**
     * Build from the user's latest entry.
     *
     * @return self|null null when the user has no entry
     */
    public static function fromEntry(?WeightEntry $entry): ?self
    {
        return $entry === null ? null : new self($entry->measured_on->toDateString(), (float) $entry->weight_kg);
    }
}

<?php

namespace App\Modules\Weight\Data;

use App\Modules\Weight\Models\WeightEntry;

/**
 * One logged weight entry, as listed on the weight page.
 */
final readonly class WeightEntryData
{
    /**
     * @param  int  $id  Entry id (used for edit and delete)
     * @param  string  $measuredOn  Y-m-d
     * @param  float  $weightKg  Weight in kilograms
     * @param  float|null  $bodyFatPct  Body fat percentage, if logged
     * @param  string|null  $note  Free text note, if any
     */
    public function __construct(
        public int $id,
        public string $measuredOn,
        public float $weightKg,
        public ?float $bodyFatPct,
        public ?string $note,
    ) {}

    /**
     * Build from a stored entry.
     */
    public static function fromEntry(WeightEntry $entry): self
    {
        return new self(
            $entry->id,
            $entry->measured_on->toDateString(),
            (float) $entry->weight_kg,
            $entry->body_fat_pct === null ? null : (float) $entry->body_fat_pct,
            $entry->note,
        );
    }
}

<?php

namespace App\Modules\Weight\Data;

/**
 * One chart point: the day's weight and its 7-day trailing average.
 */
final readonly class WeightPoint
{
    /**
     * @param  string  $date  Y-m-d
     * @param  float  $weightKg  Weight that day
     * @param  float  $average7d  Mean of entries in the 7 calendar days ending on $date, 2 dp
     */
    public function __construct(
        public string $date,
        public float $weightKg,
        public float $average7d,
    ) {}
}

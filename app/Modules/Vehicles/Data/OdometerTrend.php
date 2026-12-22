<?php

namespace App\Modules\Vehicles\Data;

/**
 * Where a car's odometer is now and how fast it moves.
 */
final readonly class OdometerTrend
{
    /**
     * @param  int  $currentKm  Latest known odometer value (0 without any)
     * @param  float|null  $kmPerDay  Average over the last year; null without at least a week of history or movement
     */
    public function __construct(
        public int $currentKm,
        public ?float $kmPerDay,
    ) {}
}

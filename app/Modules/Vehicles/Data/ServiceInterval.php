<?php

namespace App\Modules\Vehicles\Data;

/**
 * How often a service is due: every N km, every N months, or both (whichever comes first).
 */
final readonly class ServiceInterval
{
    /**
     * @param  int|null  $km  Interval in km
     * @param  int|null  $months  Interval in months
     */
    public function __construct(
        public ?int $km,
        public ?int $months,
    ) {}
}

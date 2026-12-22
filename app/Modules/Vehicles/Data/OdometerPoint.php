<?php

namespace App\Modules\Vehicles\Data;

use Carbon\CarbonImmutable;

/**
 * One known odometer value on a day: from a reading or a service record.
 */
final readonly class OdometerPoint
{
    /**
     * @param  CarbonImmutable  $on  Local date
     * @param  int  $km  Odometer value in km
     */
    public function __construct(
        public CarbonImmutable $on,
        public int $km,
    ) {}
}

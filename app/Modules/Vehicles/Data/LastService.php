<?php

namespace App\Modules\Vehicles\Data;

use Carbon\CarbonImmutable;

/**
 * When and at what odometer a service type was last done.
 */
final readonly class LastService
{
    /**
     * @param  CarbonImmutable  $on  Local date of the visit
     * @param  int  $km  Odometer at the visit
     */
    public function __construct(
        public CarbonImmutable $on,
        public int $km,
    ) {}
}

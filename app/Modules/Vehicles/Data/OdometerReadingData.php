<?php

namespace App\Modules\Vehicles\Data;

use App\Modules\Vehicles\Models\OdometerReading;

/**
 * One odometer reading, as listed on the car page.
 */
final readonly class OdometerReadingData
{
    /**
     * @param  int  $id  Reading id (for delete)
     * @param  string  $readOn  Y-m-d
     * @param  int  $km  Odometer value
     */
    public function __construct(
        public int $id,
        public string $readOn,
        public int $km,
    ) {}

    /**
     * Build from a stored reading.
     */
    public static function fromReading(OdometerReading $reading): self
    {
        return new self($reading->id, $reading->read_on->toDateString(), $reading->km);
    }
}

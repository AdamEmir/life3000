<?php

namespace App\Modules\Vehicles\Data;

use App\Modules\Vehicles\Models\Vehicle;
use Carbon\CarbonImmutable;

/**
 * A car as listed and as headed on its page.
 */
final readonly class VehicleData
{
    /**
     * @param  int  $id  Vehicle id
     * @param  string  $name  The user's name for it, e.g. "Myvi"
     * @param  string|null  $make  e.g. Perodua
     * @param  string|null  $model  e.g. Myvi 1.5 AV
     * @param  int|null  $year  Year of manufacture
     * @param  string|null  $plate  e.g. WXY 1234
     * @param  int  $currentKm  Latest known odometer
     * @param  float|null  $kmPerDay  Average over the last year, when known
     * @param  string  $status  The most urgent status: overdue, due_soon, ok or unknown
     * @param  UpcomingServiceData|null  $next  The most urgent service that has history
     * @param  RoadTaxData  $roadTax  Road tax expiry and status
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $make,
        public ?string $model,
        public ?int $year,
        public ?string $plate,
        public int $currentKm,
        public ?float $kmPerDay,
        public string $status,
        public ?UpcomingServiceData $next,
        public RoadTaxData $roadTax,
    ) {}

    /**
     * Build from a car and its overview; the road tax status is worked out against the user's today.
     */
    public static function from(Vehicle $vehicle, VehicleOverview $overview, CarbonImmutable $today): self
    {
        return new self(
            $vehicle->id,
            $vehicle->name,
            $vehicle->make,
            $vehicle->model,
            $vehicle->year,
            $vehicle->plate,
            $overview->trend->currentKm,
            $overview->trend->kmPerDay,
            $overview->status->value,
            $overview->next(),
            RoadTaxData::of($vehicle, $today),
        );
    }
}

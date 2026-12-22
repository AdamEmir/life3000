<?php

namespace App\Modules\Vehicles\Data;

/**
 * The most urgent service across a user's cars, for the Today page.
 */
final readonly class NextVehicleService
{
    /**
     * @param  int  $vehicleId  The car (for the link)
     * @param  string  $vehicleName  The car's name
     * @param  UpcomingServiceData  $service  The service and when it is due
     */
    public function __construct(
        public int $vehicleId,
        public string $vehicleName,
        public UpcomingServiceData $service,
    ) {}
}

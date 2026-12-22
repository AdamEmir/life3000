<?php

namespace App\Modules\Vehicles\Data;

use App\Modules\Vehicles\Enums\ServiceStatus;

/**
 * A car's odometer trend, its tracked services by urgency, and its most urgent status.
 */
final readonly class VehicleOverview
{
    /**
     * @param  OdometerTrend  $trend  Current km and km per day
     * @param  list<UpcomingServiceData>  $services  Most urgent first
     * @param  ServiceStatus  $status  The most urgent known status; Unknown only when nothing has history
     */
    public function __construct(
        public OdometerTrend $trend,
        public array $services,
        public ServiceStatus $status,
    ) {}

    /**
     * The most urgent service that has history, or null.
     */
    public function next(): ?UpcomingServiceData
    {
        foreach ($this->services as $service) {
            if ($service->status !== ServiceStatus::Unknown->value) {
                return $service;
            }
        }

        return null;
    }
}

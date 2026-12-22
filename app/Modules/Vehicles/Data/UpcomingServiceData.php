<?php

namespace App\Modules\Vehicles\Data;

use App\Modules\Vehicles\Models\VehicleServiceSchedule;

/**
 * One tracked service of a car and when it is next due, as shown on the car page and Today.
 */
final readonly class UpcomingServiceData
{
    /**
     * @param  int  $serviceTypeId  Service type id (for "Log last service" and the schedule)
     * @param  string  $name  Name in the user's language
     * @param  int|null  $intervalKm  This car's interval in km
     * @param  int|null  $intervalMonths  This car's interval in months
     * @param  string|null  $lastServicedOn  Y-m-d of the last time it was done
     * @param  int|null  $lastKm  Odometer that time
     * @param  int|null  $dueKm  Odometer at which it is due
     * @param  string|null  $dueOn  Y-m-d by which it is due
     * @param  string|null  $estimatedOn  Y-m-d the km limit is expected
     * @param  int|null  $remainingKm  Km left (negative when overdue)
     * @param  int|null  $daysLeft  Days left (negative when overdue)
     * @param  string  $status  overdue, due_soon, ok or unknown
     * @param  'km'|'date'|null  $dueBy  Which limit is expected first
     */
    public function __construct(
        public int $serviceTypeId,
        public string $name,
        public ?int $intervalKm,
        public ?int $intervalMonths,
        public ?string $lastServicedOn,
        public ?int $lastKm,
        public ?int $dueKm,
        public ?string $dueOn,
        public ?string $estimatedOn,
        public ?int $remainingKm,
        public ?int $daysLeft,
        public string $status,
        public ?string $dueBy,
    ) {}

    /**
     * Build from a schedule (with its serviceType loaded), its last service and the calculated due.
     */
    public static function from(VehicleServiceSchedule $schedule, ?LastService $last, ServiceDue $due): self
    {
        return new self(
            $schedule->service_type_id,
            $schedule->serviceType->displayName(),
            $schedule->interval_km,
            $schedule->interval_months,
            $last?->on->toDateString(),
            $last?->km,
            $due->dueKm,
            $due->dueOn?->toDateString(),
            $due->estimatedOn?->toDateString(),
            $due->remainingKm,
            $due->daysLeft,
            $due->status->value,
            $due->dueBy,
        );
    }
}

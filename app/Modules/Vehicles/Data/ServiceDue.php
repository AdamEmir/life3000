<?php

namespace App\Modules\Vehicles\Data;

use App\Modules\Vehicles\Enums\ServiceStatus;
use Carbon\CarbonImmutable;

/**
 * When a tracked service is next due, as worked out by NextServiceCalculator.
 */
final readonly class ServiceDue
{
    /**
     * @param  int|null  $dueKm  Odometer at which the km limit is reached
     * @param  CarbonImmutable|null  $dueOn  Date the months limit is reached
     * @param  CarbonImmutable|null  $estimatedOn  Estimated date the km limit is reached, from km per day
     * @param  int|null  $remainingKm  Km left until $dueKm (negative when past it)
     * @param  int|null  $daysLeft  Days left until $dueOn (negative when past it)
     * @param  ServiceStatus  $status  Overdue, due soon, ok, or unknown without history
     * @param  'km'|'date'|null  $dueBy  Which limit is expected first
     */
    public function __construct(
        public ?int $dueKm,
        public ?CarbonImmutable $dueOn,
        public ?CarbonImmutable $estimatedOn,
        public ?int $remainingKm,
        public ?int $daysLeft,
        public ServiceStatus $status,
        public ?string $dueBy,
    ) {}
}

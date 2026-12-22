<?php

namespace App\Modules\Vehicles\Services;

use App\Models\User;
use App\Modules\Vehicles\Data\LastService;
use App\Modules\Vehicles\Data\NextVehicleService;
use App\Modules\Vehicles\Data\OdometerPoint;
use App\Modules\Vehicles\Data\ServiceInterval;
use App\Modules\Vehicles\Data\UpcomingServiceData;
use App\Modules\Vehicles\Data\VehicleOverview;
use App\Modules\Vehicles\Enums\ServiceStatus;
use App\Modules\Vehicles\Models\Vehicle;
use Carbon\CarbonImmutable;

/**
 * Maps a car's loaded readings, records and schedules onto the pure due-date services.
 */
class UpcomingServices
{
    /** Relations forVehicle() reads; eager-load them to avoid one query per car. */
    public const array RELATIONS = ['odometerReadings', 'serviceRecords.items', 'schedules.serviceType'];

    /**
     * @param  OdometerStats  $stats  Current km and km per day
     * @param  NextServiceCalculator  $calculator  The next-due rule
     */
    public function __construct(
        private readonly OdometerStats $stats,
        private readonly NextServiceCalculator $calculator,
    ) {}

    /**
     * The car's trend, its tracked services by urgency and its most urgent status.
     *
     * Services sort by status (overdue, due soon, ok, unknown), then by the earlier of the due date and the estimated
     * km date (none last), then by name. The last service of a type is its item on the latest record (by date, then
     * km, then id, so the pick never depends on load order).
     */
    public function forVehicle(Vehicle $vehicle, CarbonImmutable $today): VehicleOverview
    {
        $points = [];
        foreach ($vehicle->odometerReadings as $reading) {
            $points[] = new OdometerPoint($reading->read_on, $reading->km);
        }

        /** @var array<int, LastService> $lastByType */
        $lastByType = [];
        foreach ($vehicle->serviceRecords->sortByDesc(fn ($r) => [$r->serviced_on->toDateString(), $r->odometer_km, $r->id]) as $record) {
            $points[] = new OdometerPoint($record->serviced_on, $record->odometer_km);
            foreach ($record->items as $item) {
                $lastByType[$item->service_type_id] ??= new LastService($record->serviced_on, $record->odometer_km);
            }
        }

        $trend = $this->stats->trend($points);

        $services = [];
        foreach ($vehicle->schedules as $schedule) {
            $last = $lastByType[$schedule->service_type_id] ?? null;
            $due = $this->calculator->calculate(
                new ServiceInterval($schedule->interval_km, $schedule->interval_months),
                $last,
                $trend,
                $today,
            );
            $services[] = UpcomingServiceData::from($schedule, $last, $due);
        }

        usort($services, fn (UpcomingServiceData $a, UpcomingServiceData $b) => [ServiceStatus::from($a->status)->rank(), self::firstDate($a) ?? '9999-12-31', mb_strtolower($a->name)]
            <=> [ServiceStatus::from($b->status)->rank(), self::firstDate($b) ?? '9999-12-31', mb_strtolower($b->name)]);

        $known = array_filter($services, fn (UpcomingServiceData $s) => $s->status !== ServiceStatus::Unknown->value);
        $status = $known === [] ? ServiceStatus::Unknown : ServiceStatus::from(reset($known)->status);

        return new VehicleOverview($trend, $services, $status);
    }

    /**
     * The most urgent service with history across the user's cars: lowest status rank, then the earliest of the due
     * date and the estimated km date. Null without cars or without any service history.
     */
    public function mostUrgentFor(User $user): ?NextVehicleService
    {
        $today = $user->today();
        $best = null;

        foreach ($user->vehicles()->with(self::RELATIONS)->get() as $vehicle) {
            $next = $this->forVehicle($vehicle, $today)->next();
            if ($next !== null && ($best === null || self::urgency($next) < self::urgency($best->service))) {
                $best = new NextVehicleService($vehicle->id, $vehicle->name, $next);
            }
        }

        return $best;
    }

    /**
     * Sort key by urgency: status rank, then the first due date (none last).
     *
     * @return array{int, string}
     */
    private static function urgency(UpcomingServiceData $service): array
    {
        return [ServiceStatus::from($service->status)->rank(), self::firstDate($service) ?? '9999-12-31'];
    }

    /**
     * The earlier of a service's due date and estimated km date (Y-m-d), or null without either.
     */
    public static function firstDate(UpcomingServiceData $service): ?string
    {
        $dates = array_filter([$service->dueOn, $service->estimatedOn]);

        return $dates === [] ? null : min($dates);
    }
}

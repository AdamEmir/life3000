<?php

namespace App\Modules\Vehicles\Reminders;

use App\Models\User;
use App\Modules\Reminders\Contracts\ReminderSource;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Enums\ReminderKind;
use App\Modules\Vehicles\Data\UpcomingServiceData;
use App\Modules\Vehicles\Enums\ServiceStatus;
use App\Modules\Vehicles\Models\Vehicle;
use App\Modules\Vehicles\Services\UpcomingServices;
use App\Support\DisplayDate;
use Carbon\CarbonImmutable;

/**
 * Reminds when a car service is due soon, and again when it becomes overdue. Logging the service changes the due
 * state, so the reminder re-arms for the next cycle.
 */
class ServiceDueReminders implements ReminderSource
{
    public function __construct(private readonly UpcomingServices $services) {}

    /**
     * {@inheritDoc}
     */
    public function type(): string
    {
        return 'service_due';
    }

    /**
     * {@inheritDoc}
     */
    public function kind(): ReminderKind
    {
        return ReminderKind::Event;
    }

    /**
     * {@inheritDoc}
     */
    public function label(): string
    {
        return __('Car service reminders');
    }

    /**
     * {@inheritDoc}
     */
    public function description(): string
    {
        return __('When a service is due within 1,000 km or 30 days, and again if it becomes overdue.');
    }

    /**
     * {@inheritDoc}
     */
    public function defaultEnabled(): bool
    {
        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function defaultTime(): ?string
    {
        return null;
    }

    /**
     * {@inheritDoc}
     *
     * "Today" is the user's local day from $localNow, so a dispatcher run and this source agree on the date.
     */
    public function due(User $user, CarbonImmutable $localNow): array
    {
        $today = $localNow->startOfDay();
        $reminders = [];

        foreach ($user->vehicles()->with(UpcomingServices::RELATIONS)->get() as $vehicle) {
            foreach ($this->services->forVehicle($vehicle, $today)->services as $service) {
                if (in_array($service->status, [ServiceStatus::DueSoon->value, ServiceStatus::Overdue->value], true)) {
                    $reminders[] = $this->reminder($vehicle, $service);
                }
            }
        }

        return $reminders;
    }

    /**
     * {@inheritDoc}
     */
    public function summary(array $reminders): Reminder
    {
        $vehicleIds = array_unique(array_map(
            fn (Reminder $reminder) => explode(':', $reminder->subject)[1] ?? '',
            $reminders,
        ));

        return new Reminder(
            'summary',
            '',
            __('Car services need attention'),
            __(':count services are due soon or overdue.', ['count' => count($reminders)]),
            count($vehicleIds) === 1 && ctype_digit($vehicleIds[0])
                ? route('vehicles.show', (int) $vehicleIds[0], absolute: false)
                : route('vehicles.index', absolute: false),
        );
    }

    /**
     * The reminder for one due-soon or overdue service of a car.
     */
    private function reminder(Vehicle $vehicle, UpcomingServiceData $service): Reminder
    {
        $overdue = $service->status === ServiceStatus::Overdue->value;
        $params = [
            'vehicle' => $vehicle->name,
            'date' => $service->dueOn === null ? '' : DisplayDate::format($service->dueOn),
            'km' => $service->dueKm === null ? '' : number_format($service->dueKm),
        ];

        $body = match (true) {
            $overdue && $service->remainingKm !== null && $service->remainingKm < 0 => __(':vehicle: was due at :km km', $params),
            $overdue => __(':vehicle: was due by :date', $params),
            $service->dueBy === 'km' => __(':vehicle: due at :km km', $params),
            default => __(':vehicle: due by :date', $params),
        };

        return new Reminder(
            "vehicle:{$vehicle->id}:service:{$service->serviceTypeId}",
            $service->status.'|'.($service->dueOn ?? '-').'|'.($service->dueKm ?? '-'),
            __($overdue ? 'Service overdue: :service' : 'Service due soon: :service', ['service' => $service->name]),
            $body,
            route('vehicles.show', $vehicle, absolute: false),
        );
    }
}

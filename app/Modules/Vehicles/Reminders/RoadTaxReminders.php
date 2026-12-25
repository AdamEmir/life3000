<?php

namespace App\Modules\Vehicles\Reminders;

use App\Models\User;
use App\Modules\Reminders\Contracts\ReminderSource;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Enums\ReminderKind;
use App\Modules\Vehicles\Enums\RoadTaxStage;
use App\Modules\Vehicles\Enums\RoadTaxStatus;
use App\Modules\Vehicles\Models\Vehicle;
use App\Support\DisplayDate;
use Carbon\CarbonImmutable;

/**
 * Reminds 30 and 7 days before a car's road tax expires, on the day, and once after it lapses. The due key holds the
 * stage and the date, so renewing (a new date) re-arms every stage.
 */
class RoadTaxReminders implements ReminderSource
{
    /**
     * {@inheritDoc}
     */
    public function type(): string
    {
        return 'road_tax';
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
        return __('Road tax reminders');
    }

    /**
     * {@inheritDoc}
     */
    public function description(): string
    {
        return __('30 and 7 days before your road tax expires, on the day, and once after it lapses.');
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
     * "Today" is the user's local day from $localNow; the day count reuses RoadTaxStatus::daysLeft().
     */
    public function due(User $user, CarbonImmutable $localNow): array
    {
        $today = $localNow->startOfDay();
        $reminders = [];

        foreach ($user->vehicles()->whereNotNull('road_tax_expires_on')->get() as $vehicle) {
            $days = RoadTaxStatus::daysLeft($vehicle->road_tax_expires_on, $today);
            $stage = RoadTaxStage::forDaysLeft($days);

            if ($stage !== null) {
                $reminders[] = $this->reminder($vehicle, $stage, $days);
            }
        }

        return $reminders;
    }

    /**
     * {@inheritDoc}
     */
    public function summary(array $reminders): Reminder
    {
        return new Reminder(
            'summary',
            '',
            __('Road tax needs attention'),
            __(':count cars have road tax expiring soon or expired.', ['count' => count($reminders)]),
            route('vehicles.index', absolute: false),
        );
    }

    /**
     * The reminder for one car at its current stage.
     */
    private function reminder(Vehicle $vehicle, RoadTaxStage $stage, int $days): Reminder
    {
        $date = $vehicle->road_tax_expires_on->toDateString();
        $params = [
            'vehicle' => $vehicle->plate === null || $vehicle->plate === '' ? $vehicle->name : "{$vehicle->name} ({$vehicle->plate})",
            'date' => DisplayDate::format($vehicle->road_tax_expires_on),
        ];

        $title = match (true) {
            $stage === RoadTaxStage::Expired => __('Road tax expired'),
            $stage === RoadTaxStage::D0 => __('Road tax expires today'),
            $days === 1 => __('Road tax expires tomorrow'),
            default => __('Road tax expires in :days days', ['days' => $days]),
        };

        return new Reminder(
            "vehicle:{$vehicle->id}:road_tax",
            "{$stage->value}|{$date}",
            $title,
            $stage === RoadTaxStage::Expired
                ? __(':vehicle: expired on :date. Renew it and update the date.', $params)
                : __(':vehicle: expires on :date', $params),
            route('vehicles.show', $vehicle, absolute: false),
        );
    }
}

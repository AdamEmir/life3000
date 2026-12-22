<?php

namespace App\Modules\Vehicles\Services;

use App\Modules\Vehicles\Data\LastService;
use App\Modules\Vehicles\Data\OdometerTrend;
use App\Modules\Vehicles\Data\ServiceDue;
use App\Modules\Vehicles\Data\ServiceInterval;
use App\Modules\Vehicles\Enums\ServiceStatus;
use Carbon\CarbonImmutable;

/**
 * The next-due rule: a service is due at last km + interval km or last date + interval months, whichever comes first.
 */
class NextServiceCalculator
{
    /** Due soon within this many km of the km limit. */
    public const int DUE_SOON_KM = 1000;

    /** Due soon within this many days of the date limit. */
    public const int DUE_SOON_DAYS = 30;

    /**
     * Work out when a service is next due.
     *
     * Overdue once either limit is passed; due soon within 1,000 km or 30 days; unknown without a previous service.
     * Months are added without overflow (31 Aug + 6 months = 28 Feb). The km limit gets an estimated date only while
     * it is still ahead and the car has a km-per-day average.
     */
    public function calculate(ServiceInterval $interval, ?LastService $last, OdometerTrend $trend, CarbonImmutable $today): ServiceDue
    {
        if ($last === null) {
            return new ServiceDue(null, null, null, null, null, ServiceStatus::Unknown, null);
        }

        // Dates from the database are midnight UTC while the user's today is midnight in their own zone: compare
        // calendar days only, or the day count is off by one on either side of UTC.
        $today = CarbonImmutable::parse($today->toDateString());

        $dueKm = $interval->km === null ? null : $last->km + $interval->km;
        $dueOn = $interval->months === null ? null : $last->on->addMonthsNoOverflow($interval->months);
        $remainingKm = $dueKm === null ? null : $dueKm - $trend->currentKm;
        $daysLeft = $dueOn === null ? null : (int) $today->diffInDays($dueOn, false);
        $estimatedOn = $remainingKm !== null && $remainingKm >= 0 && $trend->kmPerDay !== null && $trend->kmPerDay > 0
            ? $today->addDays((int) ceil($remainingKm / $trend->kmPerDay))
            : null;

        return new ServiceDue(
            $dueKm,
            $dueOn,
            $estimatedOn,
            $remainingKm,
            $daysLeft,
            $this->status($remainingKm, $daysLeft),
            $this->dueBy($dueKm, $dueOn, $estimatedOn),
        );
    }

    /**
     * Overdue, due soon or ok, from whichever limits exist.
     */
    private function status(?int $remainingKm, ?int $daysLeft): ServiceStatus
    {
        if (($remainingKm !== null && $remainingKm < 0) || ($daysLeft !== null && $daysLeft < 0)) {
            return ServiceStatus::Overdue;
        }

        if (($remainingKm !== null && $remainingKm <= self::DUE_SOON_KM) || ($daysLeft !== null && $daysLeft <= self::DUE_SOON_DAYS)) {
            return ServiceStatus::DueSoon;
        }

        return ServiceStatus::Ok;
    }

    /**
     * Which limit is expected first: the earlier of the date limit and the estimated km date ('date' on a tie).
     *
     * Without an estimate for the km limit, the date limit is the one with a date, so it is named.
     *
     * @return 'km'|'date'|null
     */
    private function dueBy(?int $dueKm, ?CarbonImmutable $dueOn, ?CarbonImmutable $estimatedOn): ?string
    {
        if ($dueOn !== null && $estimatedOn !== null) {
            return $estimatedOn < $dueOn ? 'km' : 'date';
        }

        if ($dueOn !== null) {
            return 'date';
        }

        return $dueKm !== null ? 'km' : null;
    }
}

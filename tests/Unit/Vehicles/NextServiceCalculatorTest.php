<?php

use App\Modules\Vehicles\Data\LastService;
use App\Modules\Vehicles\Data\OdometerTrend;
use App\Modules\Vehicles\Data\ServiceDue;
use App\Modules\Vehicles\Data\ServiceInterval;
use App\Modules\Vehicles\Enums\ServiceStatus;
use App\Modules\Vehicles\Services\NextServiceCalculator;
use Carbon\CarbonImmutable;

function serviceDue(?LastService $last, int $currentKm, ?float $kmPerDay, ServiceInterval $interval = new ServiceInterval(10000, 6)): ServiceDue
{
    return (new NextServiceCalculator)->calculate(
        $interval,
        $last,
        new OdometerTrend($currentKm, $kmPerDay),
        CarbonImmutable::parse('2026-12-22'),
    );
}

function lastService(string $on, int $km): LastService
{
    return new LastService(CarbonImmutable::parse($on), $km);
}

it('km limit comes first', function () {
    $d = serviceDue(lastService('2026-10-01', 40000), 49500, 50.0);

    expect($d->dueKm)->toBe(50000)
        ->and($d->remainingKm)->toBe(500)
        ->and($d->estimatedOn?->toDateString())->toBe('2027-01-01')
        ->and($d->dueOn?->toDateString())->toBe('2027-04-01')
        ->and($d->status)->toBe(ServiceStatus::DueSoon)
        ->and($d->dueBy)->toBe('km');
});

it('date limit comes first', function () {
    $d = serviceDue(lastService('2026-07-10', 40000), 42000, 10.0);

    expect($d->dueOn?->toDateString())->toBe('2027-01-10')
        ->and($d->daysLeft)->toBe(19)
        ->and($d->estimatedOn?->toDateString())->toBe('2029-03-01')
        ->and($d->status)->toBe(ServiceStatus::DueSoon)
        ->and($d->dueBy)->toBe('date');
});

it('is ok well before both limits', function () {
    $d = serviceDue(lastService('2026-12-01', 45000), 45500, 40.0);

    expect($d->remainingKm)->toBe(9500)
        ->and($d->estimatedOn?->toDateString())->toBe('2027-08-17')
        ->and($d->dueOn?->toDateString())->toBe('2027-06-01')
        ->and($d->daysLeft)->toBe(161)
        ->and($d->status)->toBe(ServiceStatus::Ok)
        ->and($d->dueBy)->toBe('date');
});

it('is overdue past the km limit', function () {
    $d = serviceDue(lastService('2026-11-01', 40000), 50200, 50.0);

    expect($d->remainingKm)->toBe(-200)
        ->and($d->estimatedOn)->toBeNull()
        ->and($d->status)->toBe(ServiceStatus::Overdue);
});

it('is overdue past the date', function () {
    $d = serviceDue(lastService('2026-05-01', 40000), 41000, 5.0);

    expect($d->dueOn?->toDateString())->toBe('2026-11-01')
        ->and($d->daysLeft)->toBe(-51)
        ->and($d->status)->toBe(ServiceStatus::Overdue);
});

it('is due soon at exactly 1000 km or 30 days', function () {
    expect(serviceDue(lastService('2026-12-01', 40000), 49000, null)->status)->toBe(ServiceStatus::DueSoon);

    // 1001 km left; due on 2027-01-22, 31 days away.
    $ok = serviceDue(lastService('2026-07-22', 40000), 48999, null, new ServiceInterval(10000, 6));
    expect($ok->remainingKm)->toBe(1001)
        ->and($ok->daysLeft)->toBe(31)
        ->and($ok->status)->toBe(ServiceStatus::Ok);

    // Due on 2027-01-21, exactly 30 days away.
    expect(serviceDue(lastService('2026-07-21', 40000), 40000, null)->status)->toBe(ServiceStatus::DueSoon);
});

it('does not overflow month ends', function () {
    expect(serviceDue(lastService('2026-08-31', 40000), 40000, null)->dueOn?->toDateString())->toBe('2027-02-28');
});

it('handles km-only and months-only intervals', function () {
    $kmOnly = serviceDue(lastService('2026-12-01', 40000), 41000, null, new ServiceInterval(10000, null));
    expect($kmOnly->dueOn)->toBeNull()
        ->and($kmOnly->daysLeft)->toBeNull()
        ->and($kmOnly->dueKm)->toBe(50000)
        ->and($kmOnly->dueBy)->toBe('km');

    $monthsOnly = serviceDue(lastService('2026-12-01', 40000), 41000, 50.0, new ServiceInterval(null, 24));
    expect($monthsOnly->dueKm)->toBeNull()
        ->and($monthsOnly->remainingKm)->toBeNull()
        ->and($monthsOnly->estimatedOn)->toBeNull()
        ->and($monthsOnly->dueOn?->toDateString())->toBe('2028-12-01')
        ->and($monthsOnly->dueBy)->toBe('date');
});

it('no history is unknown', function () {
    $d = serviceDue(null, 45000, 50.0);

    expect($d->status)->toBe(ServiceStatus::Unknown)
        ->and([$d->dueKm, $d->dueOn, $d->estimatedOn, $d->remainingKm, $d->daysLeft, $d->dueBy])
        ->each->toBeNull();
});

it('parked car has no estimate', function () {
    $d = serviceDue(lastService('2026-12-01', 40000), 45000, null);

    expect($d->remainingKm)->toBe(5000)
        ->and($d->estimatedOn)->toBeNull()
        ->and($d->dueBy)->toBe('date');
});

it('never divides by a zero km per day', function () {
    $d = serviceDue(lastService('2026-06-01', 45000), 50010, 0.0);

    expect($d->estimatedOn)->toBeNull()
        ->and($d->remainingKm)->toBe(4990);
});

it('counts days in the user calendar east of UTC', function () {
    $d = (new NextServiceCalculator)->calculate(
        new ServiceInterval(null, 6),
        lastService('2026-06-21', 40000),
        new OdometerTrend(41000, null),
        CarbonImmutable::parse('2026-12-22', 'Asia/Kuala_Lumpur'),
    );

    expect($d->daysLeft)->toBe(-1)
        ->and($d->status)->toBe(ServiceStatus::Overdue);
});

it('counts days in the user calendar west of UTC', function () {
    $d = (new NextServiceCalculator)->calculate(
        new ServiceInterval(null, 6),
        lastService('2026-06-23', 40000),
        new OdometerTrend(41000, null),
        CarbonImmutable::parse('2026-12-22', 'America/New_York'),
    );

    expect($d->daysLeft)->toBe(1);
});

it('names the date on a tie even for a user east of UTC', function () {
    // Due on 2027-01-01 by date; 500 km at 50 km/day is also 2027-01-01.
    $d = (new NextServiceCalculator)->calculate(
        new ServiceInterval(10000, 6),
        lastService('2026-07-01', 40000),
        new OdometerTrend(49500, 50.0),
        CarbonImmutable::parse('2026-12-22', 'Asia/Kuala_Lumpur'),
    );

    expect($d->estimatedOn?->toDateString())->toBe('2027-01-01')
        ->and($d->dueBy)->toBe('date');
});

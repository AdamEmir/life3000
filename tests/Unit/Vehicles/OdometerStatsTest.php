<?php

use App\Modules\Vehicles\Data\OdometerPoint;
use App\Modules\Vehicles\Services\OdometerStats;
use Carbon\CarbonImmutable;

function odometerPoint(string $on, int $km): OdometerPoint
{
    return new OdometerPoint(CarbonImmutable::parse($on), $km);
}

it('averages km per day over the last year', function () {
    $t = (new OdometerStats)->trend([odometerPoint('2024-01-01', 0), odometerPoint('2026-06-25', 30000), odometerPoint('2026-12-22', 39000)]);

    expect($t->currentKm)->toBe(39000)
        ->and($t->kmPerDay)->toBe(50.0);
});

it('needs at least a week of history', function () {
    $t = (new OdometerStats)->trend([odometerPoint('2026-12-18', 100), odometerPoint('2026-12-22', 300)]);

    expect($t->currentKm)->toBe(300)
        ->and($t->kmPerDay)->toBeNull();
});

it('one reading gives the current km only', function () {
    $t = (new OdometerStats)->trend([odometerPoint('2026-12-22', 45000)]);

    expect($t->currentKm)->toBe(45000)
        ->and($t->kmPerDay)->toBeNull();
});

it('no readings gives zero', function () {
    $t = (new OdometerStats)->trend([]);

    expect($t->currentKm)->toBe(0)
        ->and($t->kmPerDay)->toBeNull();
});

it('uses the latest date, not the order given', function () {
    $t = (new OdometerStats)->trend([odometerPoint('2026-12-22', 39000), odometerPoint('2026-06-25', 30000), odometerPoint('2026-12-22', 39100)]);

    expect($t->currentKm)->toBe(39100)
        ->and($t->kmPerDay)->toBe(50.6);
});

it('a parked car has no km per day', function () {
    $t = (new OdometerStats)->trend([odometerPoint('2026-11-01', 39000), odometerPoint('2026-12-22', 39000)]);

    expect($t->kmPerDay)->toBeNull();
});

it('a barely moving car has no km per day rather than zero', function () {
    $t = (new OdometerStats)->trend([odometerPoint('2026-01-10', 50000), odometerPoint('2026-12-20', 50010)]);

    expect($t->kmPerDay)->toBeNull();
});

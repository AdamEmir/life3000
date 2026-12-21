<?php

use App\Modules\Weight\Models\WeightEntry;
use App\Modules\Weight\Services\WeightTrend;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Tests\TestCase;

uses(TestCase::class);

function weightEntries(array $rows): Collection
{
    return collect($rows)->map(fn ($kg, $date) => new WeightEntry(['measured_on' => $date, 'weight_kg' => $kg]))->values();
}

it('averages over the 7 calendar days ending on each date', function () {
    $series = (new WeightTrend)->series(weightEntries(['2026-12-01' => 80, '2026-12-03' => 79, '2026-12-10' => 78]));

    expect(array_map(fn ($p) => $p->average7d, $series))->toBe([80.0, 79.5, 78.0]);
});

it('equals the weight for a single entry', function () {
    $series = (new WeightTrend)->series(weightEntries(['2026-12-01' => 71.3]));

    expect($series[0]->average7d)->toBe(71.3)->and($series[0]->weightKg)->toBe(71.3);
});

it('sorts unsorted input by date', function () {
    $series = (new WeightTrend)->series(weightEntries(['2026-12-10' => 78, '2026-12-01' => 80]));

    expect(array_map(fn ($p) => $p->date, $series))->toBe(['2026-12-01', '2026-12-10']);
});

it('includes the entry 6 days back and excludes the one 7 days back', function () {
    $series = (new WeightTrend)->series(weightEntries(['2026-12-01' => 90, '2026-12-02' => 80, '2026-12-08' => 70]));

    // 12-08 window is 12-02..12-08: 12-02 (day -6) in, 12-01 (day -7) out.
    expect($series[2]->average7d)->toBe(75.0);
});

it('drops leading points before the from date but still uses them in the average', function () {
    $series = (new WeightTrend)->series(
        weightEntries(['2026-12-01' => 90, '2026-12-05' => 80, '2026-12-06' => 70]),
        CarbonImmutable::parse('2026-12-05'),
    );

    expect(array_map(fn ($p) => $p->date, $series))->toBe(['2026-12-05', '2026-12-06'])
        ->and($series[0]->average7d)->toBe(85.0)
        ->and($series[1]->average7d)->toBe(80.0);
});

it('computes a ten-year series in well under a second', function () {
    $rows = [];
    $day = CarbonImmutable::parse('2017-01-01');
    foreach (range(0, 3649) as $i) {
        $rows[$day->addDays($i)->toDateString()] = 70 + ($i % 7);
    }
    $entries = weightEntries($rows);

    $start = microtime(true);
    $series = (new WeightTrend)->series($entries);
    $elapsed = microtime(true) - $start;

    expect($series)->toHaveCount(3650)->and($elapsed)->toBeLessThan(0.5);
});

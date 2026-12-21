<?php

use App\Modules\Weight\Models\WeightEntry;
use App\Modules\Weight\Services\WeightTrend;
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

<?php

use App\Models\User;
use App\Modules\Weight\Data\LatestWeight;
use App\Modules\Weight\Models\WeightEntry;

it('finds the latest entry by measured date, not by insertion order', function () {
    $user = User::factory()->create();
    WeightEntry::factory()->for($user)->create(['measured_on' => '2026-12-20', 'weight_kg' => 80]);
    WeightEntry::factory()->for($user)->create(['measured_on' => '2026-12-10', 'weight_kg' => 82]);
    WeightEntry::factory()->for(User::factory())->create(['measured_on' => '2026-12-25', 'weight_kg' => 99]);

    expect($user->latestWeightEntry->measured_on->toDateString())->toBe('2026-12-20')
        ->and(User::factory()->create()->latestWeightEntry)->toBeNull();
});

it('turns an entry into a LatestWeight and null into null', function () {
    $entry = WeightEntry::factory()->for(User::factory())->create(['measured_on' => '2026-12-20', 'weight_kg' => 80.25]);

    expect(LatestWeight::fromEntry($entry))->toEqual(new LatestWeight('2026-12-20', 80.25))
        ->and(LatestWeight::fromEntry(null))->toBeNull();
});

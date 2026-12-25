<?php

use App\Models\User;
use App\Modules\Profile\Models\Profile;
use App\Modules\Water\Enums\WaterGoalSource;
use App\Modules\Water\Services\WaterGoal;
use App\Modules\Weight\Models\WeightEntry;

beforeEach(function () {
    $this->travelTo('2026-12-25 12:00:00');
});

function goalFor(User $user): array
{
    $goal = app(WaterGoal::class)->for($user->fresh());

    return [$goal->ml, $goal->glasses, $goal->source];
}

function weighing(float $kg, string $on = '2026-12-20'): User
{
    $user = User::factory()->create(['timezone' => 'UTC']);
    WeightEntry::factory()->for($user)->create(['measured_on' => $on, 'weight_kg' => $kg]);

    return $user;
}

it('uses 35 ml per kg in whole glasses', function () {
    expect(goalFor(weighing(80)))->toBe([2750, 11, WaterGoalSource::Weight])
        ->and(goalFor(weighing(63)))->toBe([2250, 9, WaterGoalSource::Weight]);
});

it('rounds half a glass up', function () {
    expect(goalFor(weighing(75)))->toBe([2750, 11, WaterGoalSource::Weight]);
});

it('clamps to 1.5-4 L', function () {
    expect(goalFor(weighing(40)))->toBe([1500, 6, WaterGoalSource::Weight])
        ->and(goalFor(weighing(130)))->toBe([4000, 16, WaterGoalSource::Weight]);
});

it('uses the latest weight', function () {
    $user = weighing(90, '2026-12-01');
    WeightEntry::factory()->for($user)->create(['measured_on' => '2026-12-20', 'weight_kg' => 80]);

    expect(goalFor($user)[0])->toBe(2750);
});

it('falls back to 2 litres without a weight', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);

    expect(goalFor($user))->toBe([2000, 8, WaterGoalSource::Default]);
});

it("prefers the user's own goal", function () {
    $user = weighing(80);
    Profile::factory()->for($user)->create(['water_goal_ml' => 3000]);

    expect(goalFor($user))->toBe([3000, 12, WaterGoalSource::Custom]);
});

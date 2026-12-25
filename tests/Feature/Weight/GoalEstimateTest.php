<?php

use App\Models\User;
use App\Modules\Profile\Models\Profile;
use App\Modules\Weight\Enums\GoalStatus;
use App\Modules\Weight\Models\WeightEntry;
use App\Modules\Weight\Services\GoalEstimator;

const GOAL_DATES = ['2025-12-11', '2025-12-18', '2025-12-25', '2026-01-01'];

beforeEach(function () {
    $this->travelTo('2026-01-01 12:00:00');
});

/**
 * @param  list<float>  $weights
 * @param  list<string>  $dates
 */
function goalUser(?float $goal, array $weights = [], array $dates = GOAL_DATES, string $timezone = 'UTC'): User
{
    $user = User::factory()->create(['timezone' => $timezone]);
    Profile::factory()->for($user)->create(['goal_weight_kg' => $goal]);

    foreach ($weights as $i => $kg) {
        WeightEntry::factory()->for($user)->create(['measured_on' => $dates[$i], 'weight_kg' => $kg]);
    }

    return $user->refresh();
}

function estimateFor(User $user)
{
    return app(GoalEstimator::class)->estimate($user);
}

it('estimates a date when on track', function () {
    $estimate = estimateFor(goalUser(75, [80.0, 79.5, 79.0, 78.5]));

    expect($estimate->status)->toBe(GoalStatus::OnTrack)
        ->and($estimate->date)->toBe('2026-02-19')
        ->and($estimate->weeklyKg)->toBe(-0.5)
        ->and($estimate->goalKg)->toBe(75.0)
        ->and($estimate->tooFast)->toBeFalse();
});

it('flags a pace that is too fast', function () {
    $estimate = estimateFor(goalUser(70, [80.0, 78.5, 77.0, 75.5]));

    expect($estimate->status)->toBe(GoalStatus::OnTrack)
        ->and($estimate->date)->toBe('2026-01-27')
        ->and($estimate->tooFast)->toBeTrue();
});

it('works for a weight-gain goal', function () {
    $estimate = estimateFor(goalUser(85, [80.0, 80.5, 81.0, 81.5]));

    expect($estimate->status)->toBe(GoalStatus::OnTrack)
        ->and($estimate->date)->toBe('2026-02-19');
});

it('says when the goal is more than 2 years away', function () {
    expect(estimateFor(goalUser(60, [80.000, 79.895, 79.790, 79.685]))->status)->toBe(GoalStatus::Far);
});

it('says moving away', function () {
    expect(estimateFor(goalUser(75, [80.0, 80.5, 81.0, 81.5]))->status)->toBe(GoalStatus::Away);
});

it('says steady', function () {
    expect(estimateFor(goalUser(75, [80.0, 80.0, 80.0, 80.0]))->status)->toBe(GoalStatus::Steady);
});

it('says reached', function () {
    expect(estimateFor(goalUser(75, [75.3], ['2026-01-01']))->status)->toBe(GoalStatus::Reached);
});

it('needs enough data', function () {
    expect(estimateFor(goalUser(75, [80.0, 79.5, 79.0]))->status)->toBe(GoalStatus::NotEnoughData);

    $short = goalUser(75, [80.0, 79.5, 79.0, 78.5], ['2025-12-22', '2025-12-25', '2025-12-28', '2026-01-01']);
    expect(estimateFor($short)->status)->toBe(GoalStatus::NotEnoughData);
});

it('returns no goal', function () {
    expect(estimateFor(goalUser(null, [80.0, 79.5, 79.0, 78.5]))->status)->toBe(GoalStatus::NoGoal);
});

it('ignores entries older than 28 days', function () {
    $user = goalUser(75, [80.0, 79.5, 79.0, 78.5]);
    WeightEntry::factory()->for($user)->create(['measured_on' => '2025-11-01', 'weight_kg' => 95.0]);

    $estimate = estimateFor($user);

    expect($estimate->status)->toBe(GoalStatus::OnTrack)
        ->and($estimate->date)->toBe('2026-02-19');
});

it("uses the user's today", function () {
    $this->travelTo('2025-12-31 17:00:00');

    $estimate = estimateFor(goalUser(75, [80.0, 79.5, 79.0, 78.5], timezone: 'Asia/Kuala_Lumpur'));

    expect($estimate->status)->toBe(GoalStatus::OnTrack)
        ->and($estimate->date)->toBe('2026-02-19');
});

it("only uses the user's own entries", function () {
    $user = goalUser(75, [80.0, 79.5, 79.0, 78.5]);
    $other = User::factory()->create();
    foreach (GOAL_DATES as $i => $date) {
        WeightEntry::factory()->for($other)->create(['measured_on' => $date, 'weight_kg' => 60 + $i * 5]);
    }

    $estimate = estimateFor($user);

    expect($estimate->status)->toBe(GoalStatus::OnTrack)
        ->and($estimate->date)->toBe('2026-02-19');
});

it('passes the estimate to the weight page and Today', function () {
    $user = goalUser(75, [80.0, 79.5, 79.0, 78.5]);

    $this->actingAs($user)->get('/weight')->assertInertia(fn ($page) => $page->where('goalEstimate.status', 'on_track'));
    $this->actingAs($user)->get('/dashboard')->assertInertia(fn ($page) => $page->where('goalEstimate.status', 'on_track'));
});

it('says today when the fitted line has already passed the goal', function () {
    $dates = ['2025-12-08', '2025-12-12', '2025-12-16', '2025-12-20', '2025-12-24', '2025-12-28', '2026-01-01'];

    $estimate = estimateFor(goalUser(75, [78.0, 77.4, 76.8, 76.2, 75.4, 75.0, 75.7], $dates));

    expect($estimate->status)->toBe(GoalStatus::OnTrack)
        ->and($estimate->date)->toBe('2026-01-01')
        ->and($estimate->weeklyKg)->toBe(-0.82)
        ->and($estimate->tooFast)->toBeTrue();
});

it('never gives a date in the past when the last entry is stale', function () {
    $dates = ['2025-12-05', '2025-12-10', '2025-12-15', '2025-12-20'];

    $estimate = estimateFor(goalUser(76, [78.0, 77.5, 77.0, 76.6], $dates));

    expect($estimate->status)->toBe(GoalStatus::OnTrack)
        ->and($estimate->date)->toBe('2026-01-01');
});

it('does not flag a fast pace when moving away from the goal', function () {
    $estimate = estimateFor(goalUser(70, [80.0, 81.3, 82.6, 83.9]));

    expect($estimate->status)->toBe(GoalStatus::Away)
        ->and($estimate->weeklyKg)->toBe(1.3)
        ->and($estimate->tooFast)->toBeFalse();
});

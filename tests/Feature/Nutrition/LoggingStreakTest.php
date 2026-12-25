<?php

use App\Models\User;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Services\LoggingStreak;
use App\Modules\Water\Models\WaterLog;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo('2026-12-25 12:00:00');
    $this->user = User::factory()->create(['timezone' => 'UTC']);
});

function mealsOn(User $user, string ...$dates): void
{
    foreach ($dates as $date) {
        logMeal($user, $date, MealType::Lunch, [['Nasi', 500]]);
    }
}

it('counts consecutive days ending today', function () {
    mealsOn($this->user, '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-25');

    expect(app(LoggingStreak::class)->current($this->user))->toBe(4);
});

it('keeps today open', function () {
    mealsOn($this->user, '2026-12-22', '2026-12-23', '2026-12-24');

    expect(app(LoggingStreak::class)->current($this->user))->toBe(3);
});

it('is zero when the last meal was two days ago', function () {
    mealsOn($this->user, '2026-12-22', '2026-12-23');

    expect(app(LoggingStreak::class)->current($this->user))->toBe(0);
});

it('breaks on a missed day', function () {
    mealsOn($this->user, '2026-12-21', '2026-12-22', '2026-12-24');
    expect(app(LoggingStreak::class)->current($this->user))->toBe(1);

    mealsOn($this->user, '2026-12-25');
    expect(app(LoggingStreak::class)->current($this->user))->toBe(2);
});

it('is zero after two empty days', function () {
    mealsOn($this->user, '2026-12-20', '2026-12-21');

    expect(app(LoggingStreak::class)->current($this->user))->toBe(0);
});

it('is repaired by a back-filled day', function () {
    mealsOn($this->user, '2026-12-22', '2026-12-24', '2026-12-25');
    expect(app(LoggingStreak::class)->current($this->user))->toBe(2);

    mealsOn($this->user, '2026-12-23');
    expect(app(LoggingStreak::class)->current($this->user))->toBe(4);
});

it('counts a day once', function () {
    mealsOn($this->user, '2026-12-25', '2026-12-25', '2026-12-25', '2026-12-24');

    expect(app(LoggingStreak::class)->current($this->user))->toBe(2);
});

it('uses the users time zone', function () {
    $this->travelTo('2026-12-24 17:30:00');
    $kl = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    mealsOn($kl, '2026-12-24', '2026-12-25');
    mealsOn($this->user, '2026-12-24', '2026-12-25');

    expect(app(LoggingStreak::class)->current($kl))->toBe(2)
        ->and(app(LoggingStreak::class)->current($this->user))->toBe(1);
});

it('ignores water and other users', function () {
    WaterLog::factory()->for($this->user)->create(['drunk_on' => '2026-12-25']);
    mealsOn(User::factory()->create(), '2026-12-24', '2026-12-25');

    expect(app(LoggingStreak::class)->current($this->user))->toBe(0);
});

it('lists the logged dates of a week', function () {
    mealsOn($this->user, '2026-12-21', '2026-12-23', '2026-12-23');
    mealsOn(User::factory()->create(), '2026-12-22');

    expect(app(LoggingStreak::class)->loggedDates($this->user, CarbonImmutable::parse('2026-12-21'), CarbonImmutable::parse('2026-12-27')))
        ->toBe(['2026-12-21', '2026-12-23']);
});

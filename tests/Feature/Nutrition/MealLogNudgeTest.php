<?php

use App\Models\User;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Reminders\MealLogNudge;
use App\Modules\Reminders\Data\Reminder;

beforeEach(function () {
    $this->travelTo('2026-12-22 02:00:00'); // 10:00 in Kuala Lumpur
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
});

it('nudges when no meal is logged for the local day', function () {
    expect(app(MealLogNudge::class)->due($this->user, now()->setTimezone($this->user->timezone)))->toEqual([new Reminder(
        'meal_log',
        '2026-12-22',
        "Log today's food",
        'Nothing is logged for today yet. Add your meals in a few taps.',
        '/food',
    )]);
});

it('stays quiet once a meal is logged today', function () {
    logMeal($this->user, '2026-12-22', MealType::Breakfast, [['Roti canai', 300]]);

    expect(app(MealLogNudge::class)->due($this->user, now()->setTimezone($this->user->timezone)))->toBe([]);
});

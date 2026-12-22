<?php

use App\Modules\Nutrition\Enums\MealType;
use Carbon\CarbonImmutable;

it('orders breakfast to snack', function () {
    expect(MealType::Breakfast->rank())->toBe(0)
        ->and(MealType::Lunch->rank())->toBe(1)
        ->and(MealType::Dinner->rank())->toBe(2)
        ->and(MealType::Snack->rank())->toBe(3);
});

it('suggests a meal type from the local time', function (string $time, MealType $type) {
    expect(MealType::suggestedAt(CarbonImmutable::parse("2026-12-22 $time")))->toBe($type);
})->with([
    ['03:59', MealType::Snack],
    ['04:00', MealType::Breakfast],
    ['10:59', MealType::Breakfast],
    ['11:00', MealType::Lunch],
    ['15:59', MealType::Lunch],
    ['16:00', MealType::Snack],
    ['18:00', MealType::Dinner],
    ['21:59', MealType::Dinner],
    ['22:00', MealType::Snack],
]);

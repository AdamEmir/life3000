<?php

use App\Models\User;
use App\Modules\Nutrition\Data\NutritionTotals;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Services\FoodDiary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

it('adds up each day with food in a range', function () {
    $user = User::factory()->create();
    logMeal($user, '2026-12-14', MealType::Breakfast, [['A', 500, 30.25, 50, 10]]);
    logMeal($user, '2026-12-14', MealType::Lunch, [['B', 1300, 59.8, 150, 50]]);
    logMeal($user, '2026-12-16', MealType::Dinner, [['C', 700]]);
    logMeal($user, '2026-12-21', MealType::Dinner, [['D', 100]]);

    $days = app(FoodDiary::class)->dailyTotals($user, CarbonImmutable::parse('2026-12-14'), CarbonImmutable::parse('2026-12-20'));

    expect(array_keys($days))->toBe(['2026-12-14', '2026-12-16'])
        ->and($days['2026-12-14'])->toEqual(new NutritionTotals(1800, 90.1, 200.0, 60.0, foodCount: 2))
        ->and($days['2026-12-16']->kcal)->toBe(700);
});

it('never counts another user food', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    logMeal($b, '2026-12-14', MealType::Lunch, [['X', 900]]);

    expect(app(FoodDiary::class)->dailyTotals($a, CarbonImmutable::parse('2026-12-14'), CarbonImmutable::parse('2026-12-20')))->toBe([]);
});

it('reads a range in one query', function () {
    $user = User::factory()->create();
    foreach (range(0, 29) as $i) {
        logMeal($user, CarbonImmutable::parse('2026-12-01')->addDays($i)->toDateString(), MealType::Lunch, [['A', 500]]);
    }

    DB::enableQueryLog();
    $days = app(FoodDiary::class)->dailyTotals($user, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-30'));

    expect(DB::getQueryLog())->toHaveCount(1)->and($days)->toHaveCount(30);
});

it('adds the extra nutrients per day', function () {
    $user = User::factory()->create();
    logMeal($user, '2026-12-20', MealType::Lunch, [['A', 500, 0, 0, 0, ['sodium_mg' => 400]], ['B', 300, 0, 0, 0, ['sodium_mg' => 250]], ['C', 100]]);
    logMeal($user, '2026-12-21', MealType::Lunch, [['D', 100]]);

    $days = app(FoodDiary::class)->dailyTotals($user, CarbonImmutable::parse('2026-12-20'), CarbonImmutable::parse('2026-12-21'));

    expect($days['2026-12-20']->sodiumMg)->toBe(650)
        ->and($days['2026-12-20']->foodCount)->toBe(3)
        ->and($days['2026-12-20']->extrasKnown)->toBe(2)
        ->and($days['2026-12-21']->sodiumMg)->toBeNull();
});

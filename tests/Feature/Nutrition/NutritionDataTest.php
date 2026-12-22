<?php

use App\Models\User;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Models\Meal;
use App\Modules\Nutrition\Models\MealItem;
use App\Modules\Nutrition\Models\SavedFood;
use Illuminate\Database\UniqueConstraintViolationException;

it('deleting a user removes their meals, foods and saved foods', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    logMeal($user, '2026-12-22', MealType::Lunch, [['Nasi lemak', 640, 18.5, 80, 25], ['Teh tarik', 120]]);
    SavedFood::factory()->for($user)->create();
    $kept = logMeal($other, '2026-12-22', MealType::Dinner, [['Roti canai', 300]]);

    $user->delete();

    expect(Meal::where('user_id', $user->id)->count())->toBe(0)
        ->and(MealItem::count())->toBe(1)
        ->and(SavedFood::count())->toBe(0)
        ->and(Meal::find($kept->id))->not->toBeNull();
});

it('keeps a meal key unique per user', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $key = fake()->uuid();

    Meal::factory()->for($a)->create(['client_key' => $key]);
    Meal::factory()->for($b)->create(['client_key' => $key]);

    expect(Meal::where('client_key', $key)->count())->toBe(2);

    Meal::factory()->for($a)->create(['client_key' => $key]);
})->throws(UniqueConstraintViolationException::class);

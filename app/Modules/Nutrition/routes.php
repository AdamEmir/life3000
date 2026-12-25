<?php

use App\Modules\Nutrition\Http\Controllers\FoodDayController;
use App\Modules\Nutrition\Http\Controllers\FoodTrendsController;
use App\Modules\Nutrition\Http\Controllers\MealController;
use App\Modules\Nutrition\Http\Controllers\MealEstimateController;
use App\Modules\Nutrition\Http\Controllers\MealPhotoController;
use App\Modules\Nutrition\Http\Controllers\SavedFoodController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->prefix('food')->name('food.')->group(function () {
    Route::get('/', [FoodDayController::class, 'index'])->name('index');
    Route::get('trends', [FoodTrendsController::class, 'index'])->name('trends');

    Route::post('meals', [MealController::class, 'store'])->name('meals.store');
    Route::put('meals/{meal}', [MealController::class, 'update'])->name('meals.update')->whereNumber('meal');
    Route::delete('meals/{meal}', [MealController::class, 'destroy'])->name('meals.destroy')->whereNumber('meal');

    Route::get('meals/{meal}/photo', [MealPhotoController::class, 'show'])->name('meals.photo')->whereNumber('meal');

    Route::post('estimates/text', [MealEstimateController::class, 'text'])->name('estimates.text');
    Route::post('estimates/photo', [MealEstimateController::class, 'photo'])->name('estimates.photo');
    Route::post('estimates/refine', [MealEstimateController::class, 'refine'])->name('estimates.refine');
    Route::post('estimates/{draft}/background', [MealEstimateController::class, 'background'])->name('estimates.background')->whereNumber('draft');

    Route::post('saved-foods', [SavedFoodController::class, 'store'])->name('saved.store');
    Route::put('saved-foods/{savedFood}', [SavedFoodController::class, 'update'])->name('saved.update')->whereNumber('savedFood');
    Route::delete('saved-foods/{savedFood}', [SavedFoodController::class, 'destroy'])->name('saved.destroy')->whereNumber('savedFood');
});

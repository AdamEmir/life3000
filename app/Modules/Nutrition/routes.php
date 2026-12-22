<?php

use App\Modules\Nutrition\Http\Controllers\FoodDayController;
use App\Modules\Nutrition\Http\Controllers\MealController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->prefix('food')->name('food.')->group(function () {
    Route::get('/', [FoodDayController::class, 'index'])->name('index');

    Route::post('meals', [MealController::class, 'store'])->name('meals.store');
    Route::put('meals/{meal}', [MealController::class, 'update'])->name('meals.update')->whereNumber('meal');
    Route::delete('meals/{meal}', [MealController::class, 'destroy'])->name('meals.destroy')->whereNumber('meal');
});

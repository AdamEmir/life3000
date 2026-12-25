<?php

use App\Modules\Weight\Http\Controllers\BodyMeasurementController;
use App\Modules\Weight\Http\Controllers\WeightEntryController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->prefix('weight')->name('weight.')->group(function () {
    Route::get('/', [WeightEntryController::class, 'index'])->name('index');
    Route::post('/', [WeightEntryController::class, 'store'])->name('store');
    Route::get('measurements', [BodyMeasurementController::class, 'index'])->name('measurements.index');
    Route::post('measurements', [BodyMeasurementController::class, 'store'])->name('measurements.store');
    Route::put('measurements/{measurement}', [BodyMeasurementController::class, 'update'])->name('measurements.update')->whereNumber('measurement');
    Route::delete('measurements/{measurement}', [BodyMeasurementController::class, 'destroy'])->name('measurements.destroy')->whereNumber('measurement');
    Route::put('{entry}', [WeightEntryController::class, 'update'])->name('update')->whereNumber('entry');
    Route::delete('{entry}', [WeightEntryController::class, 'destroy'])->name('destroy')->whereNumber('entry');
});

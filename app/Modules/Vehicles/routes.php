<?php

use App\Modules\Vehicles\Http\Controllers\OdometerReadingController;
use App\Modules\Vehicles\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->prefix('vehicles')->name('vehicles.')->group(function () {
    Route::get('/', [VehicleController::class, 'index'])->name('index');
    Route::post('/', [VehicleController::class, 'store'])->name('store');
    Route::get('{vehicle}', [VehicleController::class, 'show'])->name('show')->whereNumber('vehicle');
    Route::put('{vehicle}', [VehicleController::class, 'update'])->name('update')->whereNumber('vehicle');
    Route::delete('{vehicle}', [VehicleController::class, 'destroy'])->name('destroy')->whereNumber('vehicle');

    Route::post('{vehicle}/odometer', [OdometerReadingController::class, 'store'])->name('odometer.store')->whereNumber('vehicle');
    Route::delete('{vehicle}/odometer/{reading}', [OdometerReadingController::class, 'destroy'])->name('odometer.destroy')
        ->whereNumber(['vehicle', 'reading']);
});

<?php

use App\Modules\Vehicles\Http\Controllers\OdometerReadingController;
use App\Modules\Vehicles\Http\Controllers\ReceiptScanController;
use App\Modules\Vehicles\Http\Controllers\RoadTaxController;
use App\Modules\Vehicles\Http\Controllers\ServiceReceiptController;
use App\Modules\Vehicles\Http\Controllers\ServiceRecordController;
use App\Modules\Vehicles\Http\Controllers\ServiceTypeController;
use App\Modules\Vehicles\Http\Controllers\VehicleController;
use App\Modules\Vehicles\Http\Controllers\VehicleScheduleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
    Route::prefix('vehicles')->name('vehicles.')->group(function () {
        Route::get('/', [VehicleController::class, 'index'])->name('index');
        Route::post('/', [VehicleController::class, 'store'])->name('store');
        Route::get('{vehicle}', [VehicleController::class, 'show'])->name('show')->whereNumber('vehicle');
        Route::put('{vehicle}', [VehicleController::class, 'update'])->name('update')->whereNumber('vehicle');
        Route::delete('{vehicle}', [VehicleController::class, 'destroy'])->name('destroy')->whereNumber('vehicle');

        Route::put('{vehicle}/road-tax', [RoadTaxController::class, 'update'])->name('road-tax.update')->whereNumber('vehicle');

        Route::post('{vehicle}/odometer', [OdometerReadingController::class, 'store'])->name('odometer.store')->whereNumber('vehicle');
        Route::delete('{vehicle}/odometer/{reading}', [OdometerReadingController::class, 'destroy'])->name('odometer.destroy')
            ->whereNumber(['vehicle', 'reading']);

        Route::post('{vehicle}/records', [ServiceRecordController::class, 'store'])->name('records.store')->whereNumber('vehicle');
        Route::put('{vehicle}/records/{record}', [ServiceRecordController::class, 'update'])->name('records.update')
            ->whereNumber(['vehicle', 'record']);
        Route::delete('{vehicle}/records/{record}', [ServiceRecordController::class, 'destroy'])->name('records.destroy')
            ->whereNumber(['vehicle', 'record']);

        Route::post('{vehicle}/receipts', [ReceiptScanController::class, 'store'])->name('receipts.store')->whereNumber('vehicle');
        Route::get('{vehicle}/records/{record}/receipt', [ServiceReceiptController::class, 'show'])->name('records.receipt')
            ->whereNumber(['vehicle', 'record']);

        Route::put('{vehicle}/schedules/{serviceType}', [VehicleScheduleController::class, 'update'])->name('schedules.update')
            ->whereNumber(['vehicle', 'serviceType']);
        Route::delete('{vehicle}/schedules/{serviceType}', [VehicleScheduleController::class, 'destroy'])->name('schedules.destroy')
            ->whereNumber(['vehicle', 'serviceType']);
    });

    Route::post('service-types', [ServiceTypeController::class, 'store'])->name('service-types.store');
    Route::delete('service-types/{serviceType}', [ServiceTypeController::class, 'destroy'])->name('service-types.destroy')
        ->whereNumber('serviceType');
});

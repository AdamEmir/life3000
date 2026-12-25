<?php

use App\Modules\Weight\Http\Controllers\BodyMeasurementController;
use App\Modules\Weight\Http\Controllers\ProgressPhotoController;
use App\Modules\Weight\Http\Controllers\ProgressPhotoImageController;
use App\Modules\Weight\Http\Controllers\WeightEntryController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->prefix('weight')->name('weight.')->group(function () {
    Route::get('/', [WeightEntryController::class, 'index'])->name('index');
    Route::post('/', [WeightEntryController::class, 'store'])->name('store');
    Route::get('measurements', [BodyMeasurementController::class, 'index'])->name('measurements.index');
    Route::post('measurements', [BodyMeasurementController::class, 'store'])->name('measurements.store');
    Route::put('measurements/{measurement}', [BodyMeasurementController::class, 'update'])->name('measurements.update')->whereNumber('measurement');
    Route::delete('measurements/{measurement}', [BodyMeasurementController::class, 'destroy'])->name('measurements.destroy')->whereNumber('measurement');
    Route::get('photos', [ProgressPhotoController::class, 'index'])->name('photos.index');
    Route::post('photos', [ProgressPhotoController::class, 'store'])->name('photos.store')->middleware('throttle:30,1');
    Route::delete('photos', [ProgressPhotoController::class, 'destroyAll'])->name('photos.destroy-all');
    Route::patch('photos/privacy', [ProgressPhotoController::class, 'updatePrivacy'])->name('photos.privacy');
    Route::get('photos/{photo}/image', [ProgressPhotoImageController::class, 'show'])->name('photos.image')->whereNumber('photo');
    Route::delete('photos/{photo}', [ProgressPhotoController::class, 'destroy'])->name('photos.destroy')->whereNumber('photo');
    Route::put('{entry}', [WeightEntryController::class, 'update'])->name('update')->whereNumber('entry');
    Route::delete('{entry}', [WeightEntryController::class, 'destroy'])->name('destroy')->whereNumber('entry');
});

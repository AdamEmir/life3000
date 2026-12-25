<?php

use App\Modules\Water\Http\Controllers\WaterLogController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->prefix('water')->name('water.')->group(function () {
    Route::post('/', [WaterLogController::class, 'store'])->name('store');
    Route::delete('last', [WaterLogController::class, 'destroyLast'])->name('destroyLast');
    Route::delete('{clientKey}', [WaterLogController::class, 'destroy'])->name('destroy')->whereUuid('clientKey');
});

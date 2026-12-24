<?php

use App\Modules\Account\Http\Controllers\DataExportController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
    Route::get('settings/data', [DataExportController::class, 'edit'])->name('account.data.edit');
    Route::get('settings/data/export', [DataExportController::class, 'download'])
        ->middleware([RequirePassword::class, 'throttle:6,1'])
        ->name('account.data.export');
});

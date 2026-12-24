<?php

use App\Modules\Account\Http\Controllers\DataExportController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
    // The page asks for the password on arrival, so the download link never bounces through confirm-password.
    Route::get('settings/data', [DataExportController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('account.data.edit');
    Route::get('settings/data/export', [DataExportController::class, 'download'])
        ->middleware([RequirePassword::class, 'throttle:6,1'])
        ->name('account.data.export');
});

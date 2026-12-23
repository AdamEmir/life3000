<?php

use App\Modules\Admin\Http\Controllers\AiSettingsController;
use App\Modules\Admin\Http\Controllers\AiUsageController;
use App\Modules\Admin\Http\Middleware\EnsureAdmin;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', EnsureAdmin::class])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::redirect('/', '/admin/ai')->name('index');

        Route::get('ai', [AiUsageController::class, 'index'])->name('ai.index');
        Route::get('ai/settings', [AiSettingsController::class, 'edit'])->name('ai.settings.edit');
        Route::put('ai/settings', [AiSettingsController::class, 'update'])
            ->middleware(RequirePassword::class)
            ->name('ai.settings.update');
        Route::delete('ai/settings/{key}', [AiSettingsController::class, 'destroy'])
            ->middleware(RequirePassword::class)
            ->name('ai.settings.destroy');
    });

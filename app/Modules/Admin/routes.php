<?php

use App\Modules\Admin\Http\Controllers\AiSettingsController;
use App\Modules\Admin\Http\Controllers\AiUsageController;
use App\Modules\Admin\Http\Controllers\HealthController;
use App\Modules\Admin\Http\Controllers\UserController;
use App\Modules\Admin\Http\Middleware\EnsureAdmin;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', EnsureAdmin::class])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::redirect('/', '/admin/ai')->name('index');

        // Pages with write actions ask for the password on arrival, so the first write never bounces to confirm-password
        // and loses the action. The AI usage page only reads.
        Route::get('ai', [AiUsageController::class, 'index'])->name('ai.index');
        Route::get('ai/settings', [AiSettingsController::class, 'edit'])
            ->middleware(RequirePassword::class)
            ->name('ai.settings.edit');
        Route::put('ai/settings', [AiSettingsController::class, 'update'])
            ->middleware(RequirePassword::class)
            ->name('ai.settings.update');
        Route::delete('ai/settings/{key}', [AiSettingsController::class, 'destroy'])
            ->middleware(RequirePassword::class)
            ->name('ai.settings.destroy');

        Route::get('users', [UserController::class, 'index'])
            ->middleware(RequirePassword::class)
            ->name('users.index');
        Route::post('users/{user}/disable', [UserController::class, 'disable'])
            ->middleware(RequirePassword::class)
            ->name('users.disable');
        Route::post('users/{user}/enable', [UserController::class, 'enable'])
            ->middleware(RequirePassword::class)
            ->name('users.enable');

        Route::get('health', [HealthController::class, 'index'])
            ->middleware(RequirePassword::class)
            ->name('health.index');
        Route::post('health/failed/{uuid}/retry', [HealthController::class, 'retry'])
            ->middleware(RequirePassword::class)
            ->name('health.retry');
        Route::delete('health/failed/{uuid}', [HealthController::class, 'forget'])
            ->middleware(RequirePassword::class)
            ->name('health.forget');
    });

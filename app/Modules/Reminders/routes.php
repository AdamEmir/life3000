<?php

use App\Modules\Reminders\Http\Controllers\InboxController;
use App\Modules\Reminders\Http\Controllers\NotificationSettingsController;
use App\Modules\Reminders\Http\Controllers\PushDeviceController;
use App\Modules\Reminders\Http\Controllers\QuietHoursController;
use App\Modules\Reminders\Http\Controllers\TestNotificationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->prefix('settings/notifications')->name('notifications.')->group(function () {
    Route::get('/', [NotificationSettingsController::class, 'edit'])->name('edit');
    Route::put('/', [NotificationSettingsController::class, 'update'])->name('update');
    Route::put('quiet-hours', [QuietHoursController::class, 'update'])->name('quiet-hours.update');
    Route::post('devices', [PushDeviceController::class, 'store'])->name('devices.store');
    Route::delete('devices/{subscription}', [PushDeviceController::class, 'destroy'])->whereNumber('subscription')->name('devices.destroy');
    Route::post('test', TestNotificationController::class)->name('test');
});

Route::middleware(['web', 'auth', 'verified'])->get('inbox', [InboxController::class, 'index'])->name('inbox.index');

<?php

use App\Modules\Profile\Http\Controllers\BodyProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
    Route::get('settings/body', [BodyProfileController::class, 'edit'])->name('profile.body.edit');
    Route::put('settings/body', [BodyProfileController::class, 'update'])->name('profile.body.update');
});

<?php

use App\Modules\Insights\Http\Controllers\InsightController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
    Route::get('insights', [InsightController::class, 'index'])->name('insights.index');
});

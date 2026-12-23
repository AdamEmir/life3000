<?php

use App\Modules\Insights\Http\Controllers\ChatMessageController;
use App\Modules\Insights\Http\Controllers\InsightController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
    Route::get('insights', [InsightController::class, 'index'])->name('insights.index');
    Route::post('insights/{insight}/retry', [InsightController::class, 'retry'])->name('insights.retry')->whereNumber('insight');

    Route::post('insights/chat', [ChatMessageController::class, 'store'])->name('insights.chat.store');
    Route::delete('insights/chat', [ChatMessageController::class, 'clear'])->name('insights.chat.clear');
    Route::post('insights/chat/{message}/retry', [ChatMessageController::class, 'retry'])->name('insights.chat.retry')->whereNumber('message');
    Route::delete('insights/chat/{message}', [ChatMessageController::class, 'destroy'])->name('insights.chat.destroy')->whereNumber('message');
});

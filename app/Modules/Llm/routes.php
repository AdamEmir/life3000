<?php

use App\Modules\Llm\Http\Controllers\LlmDraftController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->prefix('llm')->name('llm.')->group(function () {
    Route::get('drafts/{draft}', [LlmDraftController::class, 'show'])->name('drafts.show')->whereNumber('draft');
    Route::delete('drafts/{draft}', [LlmDraftController::class, 'destroy'])->name('drafts.destroy')->whereNumber('draft');
    Route::post('drafts/{draft}/retry', [LlmDraftController::class, 'retry'])->name('drafts.retry')->whereNumber('draft');
});

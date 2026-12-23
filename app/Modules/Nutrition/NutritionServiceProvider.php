<?php

namespace App\Modules\Nutrition;

use App\Modules\Llm\Events\LlmDraftReady;
use App\Modules\Nutrition\Listeners\SaveBackgroundEstimate;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the food module to the AI module's events.
 */
class NutritionServiceProvider extends ServiceProvider
{
    /**
     * A ready meal estimate whose sheet was closed is saved by itself.
     */
    public function boot(): void
    {
        Event::listen(LlmDraftReady::class, SaveBackgroundEstimate::class);
    }
}

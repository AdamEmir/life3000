<?php

namespace App\Modules\Insights;

use App\Modules\Insights\Console\GenerateInsightsCommand;
use Illuminate\Support\ServiceProvider;

/**
 * Registers insights:generate.
 */
class InsightsServiceProvider extends ServiceProvider
{
    /**
     * Register the generate command when running in console.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([GenerateInsightsCommand::class]);
        }
    }
}

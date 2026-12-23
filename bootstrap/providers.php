<?php

use App\Modules\Insights\InsightsServiceProvider;
use App\Modules\Llm\LlmServiceProvider;
use App\Modules\ModuleServiceProvider;
use App\Modules\Reminders\RemindersServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    ModuleServiceProvider::class,
    LlmServiceProvider::class,
    RemindersServiceProvider::class,
    InsightsServiceProvider::class,
];

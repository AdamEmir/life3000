<?php

use App\Modules\Admin\AdminServiceProvider;
use App\Modules\Insights\InsightsServiceProvider;
use App\Modules\Llm\LlmServiceProvider;
use App\Modules\ModuleServiceProvider;
use App\Modules\Nutrition\NutritionServiceProvider;
use App\Modules\Reminders\RemindersServiceProvider;
use App\Modules\Weight\WeightServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    ModuleServiceProvider::class,
    LlmServiceProvider::class,
    NutritionServiceProvider::class,
    RemindersServiceProvider::class,
    InsightsServiceProvider::class,
    AdminServiceProvider::class,
    WeightServiceProvider::class,
];

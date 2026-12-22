<?php

use App\Modules\Llm\LlmServiceProvider;
use App\Modules\ModuleServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    ModuleServiceProvider::class,
    LlmServiceProvider::class,
];

<?php

use App\Modules\Weight\Models\ProgressPhoto;
use App\Modules\Weight\Services\ProgressPhotoStore;

arch('AI, insights, admin and export never touch progress photos')
    ->expect(['App\Modules\Llm', 'App\Modules\Insights', 'App\Modules\Admin', 'App\Modules\Account'])
    ->not->toUse([ProgressPhoto::class, ProgressPhotoStore::class]);

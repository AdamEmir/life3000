<?php

use App\Modules\Nutrition\Services\NutrientLimits;
use App\Modules\Profile\Data\DailyTargets;

it('scales added sugar with the kcal target', function () {
    $limits = app(NutrientLimits::class)->for(new DailyTargets(2520, 150, 300, 70));

    expect($limits->addedSugarMaxG)->toBe(63)
        ->and($limits->fibreMinG)->toBe(25)
        ->and($limits->sodiumMaxMg)->toBe(2000)
        ->and(app(NutrientLimits::class)->for(new DailyTargets(2000, 150, 300, 70))->addedSugarMaxG)->toBe(50);
});

it('falls back to 50 g without targets', function () {
    expect(app(NutrientLimits::class)->for(null)->addedSugarMaxG)->toBe(50);
});

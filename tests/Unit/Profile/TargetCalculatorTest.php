<?php

use App\Modules\Profile\Data\BodyStats;
use App\Modules\Profile\Enums\ActivityLevel;
use App\Modules\Profile\Enums\Goal;
use App\Modules\Profile\Enums\Sex;
use App\Modules\Profile\Services\TargetCalculator;

it('calculates maintenance for an active man', function () {
    $t = (new TargetCalculator)->calculate(new BodyStats(Sex::Male, 175, 30, 80.0, ActivityLevel::Moderate, Goal::Maintain));
    expect([$t->kcal, $t->proteinG, $t->fatG, $t->carbsG])->toBe([2710, 144, 75, 365]);
});

it('never goes below the floor when losing', function () {
    $t = (new TargetCalculator)->calculate(new BodyStats(Sex::Female, 165, 25, 60.0, ActivityLevel::Light, Goal::Lose));
    expect([$t->kcal, $t->proteinG, $t->fatG, $t->carbsG])->toBe([1350, 108, 38, 144]);
});

it('applies the floor after the goal adjustment', function () {
    $t = (new TargetCalculator)->calculate(new BodyStats(Sex::Female, 150, 60, 45.0, ActivityLevel::Sedentary, Goal::Lose));
    expect($t->kcal)->toBe(1200);
});

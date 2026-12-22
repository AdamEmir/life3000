<?php

use App\Modules\Nutrition\Data\NutritionTotals;
use App\Modules\Nutrition\Services\DailyTotals;
use App\Modules\Profile\Data\DailyTargets;

it('sums without float drift', function () {
    $service = new DailyTotals;

    $sum = $service->sum([new NutritionTotals(100, 0.1, 0.2, 0.3), new NutritionTotals(50, 0.2, 0.1, 0.0)]);

    expect($sum->kcal)->toBe(150)
        ->and($sum->proteinG)->toBe(0.3)
        ->and($sum->carbsG)->toBe(0.3)
        ->and($sum->fatG)->toBe(0.3);

    $ten = $service->sum(array_fill(0, 10, new NutritionTotals(10, 0.1, 0.1, 0.1)));

    expect($ten->proteinG)->toBe(1.0);
});

it('an empty day is zero', function () {
    $sum = (new DailyTotals)->sum([]);

    expect($sum->kcal)->toBe(0)
        ->and($sum->proteinG)->toBe(0.0)
        ->and($sum->carbsG)->toBe(0.0)
        ->and($sum->fatG)->toBe(0.0);
});

it('shows what is left of the targets', function () {
    $progress = (new DailyTotals)->progress(
        new NutritionTotals(1500, 90.5, 180.0, 40.0),
        new DailyTargets(2100, 140, 230, 58),
    );

    expect($progress->remaining->kcal)->toBe(600)
        ->and($progress->remaining->proteinG)->toBe(49.5)
        ->and($progress->remaining->carbsG)->toBe(50.0)
        ->and($progress->remaining->fatG)->toBe(18.0)
        ->and($progress->kcalPercent)->toBe(71);
});

it('goes negative and past 100% when over the target', function () {
    $progress = (new DailyTotals)->progress(
        new NutritionTotals(2400, 150.0, 260.0, 70.0),
        new DailyTargets(2100, 140, 230, 58),
    );

    expect($progress->remaining->kcal)->toBe(-300)
        ->and($progress->remaining->proteinG)->toBe(-10.0)
        ->and($progress->remaining->carbsG)->toBe(-30.0)
        ->and($progress->remaining->fatG)->toBe(-12.0)
        ->and($progress->kcalPercent)->toBe(114);
});

it('has no remaining without targets', function () {
    $eaten = new NutritionTotals(1500, 90.5, 180.0, 40.0);

    $progress = (new DailyTotals)->progress($eaten, null);

    expect($progress->targets)->toBeNull()
        ->and($progress->remaining)->toBeNull()
        ->and($progress->kcalPercent)->toBeNull()
        ->and($progress->eaten)->toBe($eaten);
});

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

it('sums known extra nutrients and counts coverage', function () {
    $sum = (new DailyTotals)->sum([
        new NutritionTotals(100, 0, 0, 0, sugarG: 5.0, fibreG: 2.5, sodiumMg: 400, foodCount: 1, extrasKnown: 1),
        new NutritionTotals(200, 0, 0, 0, sugarG: 3.2, foodCount: 1, extrasKnown: 1),
        new NutritionTotals(50, 0, 0, 0, foodCount: 1, extrasKnown: 0),
    ]);

    expect($sum->kcal)->toBe(350)
        ->and($sum->sugarG)->toBe(8.2)
        ->and($sum->addedSugarG)->toBeNull()
        ->and($sum->fibreG)->toBe(2.5)
        ->and($sum->sodiumMg)->toBe(400)
        ->and($sum->foodCount)->toBe(3)
        ->and($sum->extrasKnown)->toBe(2);
});

it('keeps extras null when nothing is known', function () {
    $sum = (new DailyTotals)->sum([
        new NutritionTotals(100, 0, 0, 0, foodCount: 1),
        new NutritionTotals(100, 0, 0, 0, foodCount: 1),
    ]);

    expect($sum->sugarG)->toBeNull()
        ->and($sum->addedSugarG)->toBeNull()
        ->and($sum->fibreG)->toBeNull()
        ->and($sum->sodiumMg)->toBeNull()
        ->and($sum->extrasKnown)->toBe(0)
        ->and($sum->foodCount)->toBe(2);
});

it('leaves extras out of the remainder', function () {
    $eaten = new NutritionTotals(1500, 90.5, 180.0, 40.0, sodiumMg: 900, foodCount: 2, extrasKnown: 1);

    $remaining = (new DailyTotals)->progress($eaten, new DailyTargets(2100, 140, 230, 58))->remaining;

    expect($remaining->kcal)->toBe(600)
        ->and($remaining->sodiumMg)->toBeNull()
        ->and($remaining->sugarG)->toBeNull()
        ->and($remaining->foodCount)->toBe(0)
        ->and($remaining->extrasKnown)->toBe(0);
});

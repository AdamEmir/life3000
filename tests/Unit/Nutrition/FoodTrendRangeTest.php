<?php

use App\Modules\Nutrition\Enums\FoodTrendRange;
use Carbon\CarbonImmutable;

it('starts the range on the right day', function () {
    $today = CarbonImmutable::parse('2026-12-25');

    expect(FoodTrendRange::SevenDays->since($today)->toDateString())->toBe('2026-12-19')
        ->and(FoodTrendRange::ThirtyDays->since($today)->toDateString())->toBe('2026-11-26')
        ->and(FoodTrendRange::NinetyDays->since($today)->toDateString())->toBe('2026-09-27')
        ->and(FoodTrendRange::NinetyDays->days())->toBe(90);
});

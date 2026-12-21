<?php

use App\Modules\Weight\Enums\WeightRange;
use Carbon\CarbonImmutable;

it('does not overflow into the next month when subtracting months', function () {
    $today = CarbonImmutable::parse('2026-03-31');

    expect(WeightRange::OneMonth->since($today)->toDateString())->toBe('2026-02-28')
        ->and(WeightRange::ThreeMonths->since(CarbonImmutable::parse('2026-05-31'))->toDateString())->toBe('2026-02-28')
        ->and(WeightRange::OneYear->since(CarbonImmutable::parse('2028-02-29'))->toDateString())->toBe('2027-02-28')
        ->and(WeightRange::All->since($today))->toBeNull();
});

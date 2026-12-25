<?php

use App\Modules\Vehicles\Enums\RoadTaxStatus;
use Carbon\CarbonImmutable;

it('works out the road tax status', function (?string $expires, RoadTaxStatus $expected) {
    $today = CarbonImmutable::parse('2026-12-22');

    expect(RoadTaxStatus::of($expires === null ? null : CarbonImmutable::parse($expires), $today))->toBe($expected);
})->with([
    'not set' => [null, RoadTaxStatus::NotSet],
    'more than 30 days' => ['2027-01-22', RoadTaxStatus::Valid],
    '30 days left' => ['2027-01-21', RoadTaxStatus::ExpiringSoon],
    'today' => ['2026-12-22', RoadTaxStatus::ExpiringSoon],
    'yesterday' => ['2026-12-21', RoadTaxStatus::Expired],
]);

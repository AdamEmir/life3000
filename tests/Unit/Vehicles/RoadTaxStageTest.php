<?php

use App\Modules\Vehicles\Enums\RoadTaxStage;

it('picks the reminder stage', function (int $days, ?RoadTaxStage $stage) {
    expect(RoadTaxStage::forDaysLeft($days))->toBe($stage);
})->with([
    [31, null],
    [30, RoadTaxStage::D30],
    [8, RoadTaxStage::D30],
    [7, RoadTaxStage::D7],
    [1, RoadTaxStage::D7],
    [0, RoadTaxStage::D0],
    [-1, RoadTaxStage::Expired],
    [-30, RoadTaxStage::Expired],
    [-31, null],
]);

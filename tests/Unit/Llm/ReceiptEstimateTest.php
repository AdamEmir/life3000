<?php

use App\Modules\Llm\Data\ReceiptEstimate;
use Carbon\CarbonImmutable;

function receipt(array $json): ReceiptEstimate
{
    return ReceiptEstimate::fromModelJson(
        $json, ['engine_oil', 'oil_filter', 'air_filter'], CarbonImmutable::parse('2026-12-22'), 'Also on the receipt:',
    );
}

it('reads a receipt', function () {
    $r = receipt(json_decode('{"serviced_on":"2026-12-20","odometer_km":"52,340","workshop":" Bengkel Ah Seng ","total_cost":"RM 185.00",
      "items":[{"service":"engine_oil","cost":120},{"service":"oil_filter","cost":"25.5"},{"service":"wiper_blades","description":"Wiper blades","cost":40},
      {"service":"engine_oil","cost":10}],"other":["Labour"]}', true));

    expect($r->toArray())->toBe([
        'servicedOn' => '2026-12-20',
        'odometerKm' => 52340,
        'workshop' => 'Bengkel Ah Seng',
        'totalCost' => 185.0,
        'notes' => 'Also on the receipt: Wiper blades, Labour',
        'items' => [['serviceKey' => 'engine_oil', 'cost' => 120.0], ['serviceKey' => 'oil_filter', 'cost' => 25.5]],
    ]);
});

it('drops a date it cannot trust', function (mixed $date) {
    expect(receipt(['serviced_on' => $date])->servicedOn)->toBeNull();
})->with(['2026-12-23', '1999-12-31', 'nonsense', '2026-02-30', 20261220]);

it('leaves out receipt numbers out of range', function () {
    expect(receipt(['odometer_km' => 3000000])->odometerKm)->toBeNull()
        ->and(receipt(['odometer_km' => -5])->odometerKm)->toBeNull()
        ->and(receipt(['total_cost' => -1])->totalCost)->toBeNull()
        ->and(receipt(['total_cost' => 250000])->totalCost)->toBeNull();

    $item = receipt(['items' => [['service' => 'engine_oil', 'cost' => 'free']]])->items;
    expect($item)->toHaveCount(1)->and($item[0]->cost)->toBeNull();
});

it('is empty when nothing was read', function () {
    expect(receipt([])->isEmpty())->toBeTrue()
        ->and(receipt(['workshop' => 'X'])->isEmpty())->toBeFalse();
});

it('never crashes on an odometer that is huge or not finite', function (mixed $km) {
    expect(receipt(['odometer_km' => $km])->odometerKm)->toBeNull();
})->with([1e30, '1e999', 9.3e18, -5]);

it('never crashes on a date with trailing data', function (string $date) {
    expect(receipt(['serviced_on' => $date])->servicedOn)->toBeNull();
})->with(["2026-12-20\n", '2026-12-20 extra']);

it('still reads a valid date', function () {
    expect(receipt(['serviced_on' => '2026-12-20'])->servicedOn)->toBe('2026-12-20');
});

<?php

use App\Support\NumberInput;

it('reads whole numbers with thousands separators', function (string $typed, string $read) {
    expect(NumberInput::integer($typed))->toBe($read);
})->with([
    ['1,200', '1200'],
    ['1.200', '1200'],
    ['1 200', '1200'],
    [' 650 ', '650'],
    ['12.5', '12.5'],
    ['0,125', '0,125'],
    ['0.125', '0.125'],
]);

it('reads decimals with a comma or thousands', function (string $typed, string $read) {
    expect(NumberInput::decimal($typed))->toBe($read);
})->with([
    ['12,5', '12.5'],
    ['0,5', '0.5'],
    ['1,250.5', '1250.5'],
    ['1,000', '1000'],
    ['7.25', '7.25'],
    ['0,125', '0,125'],
    ['12,345', '12345'],
]);

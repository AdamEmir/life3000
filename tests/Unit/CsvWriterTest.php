<?php

use App\Modules\Account\Support\CsvWriter;

it('guards text that a spreadsheet could read as a formula', function (string $in, string $out) {
    expect(CsvWriter::cell($in))->toBe($out);
})->with([
    ['=1+1', "'=1+1"],
    ['+1', "'+1"],
    ['-5 kg', "'-5 kg"],
    ['@x', "'@x"],
    ["\tx", "'\tx"],
    ["\rx", "'\rx"],
    ['plain', 'plain'],
    ['', ''],
]);

it('never prefixes numbers', function (int|float|string $in, string $out) {
    expect(CsvWriter::cell($in))->toBe($out);
})->with([
    ['-7.5', '-7.5'],
    [-7.5, '-7.5'],
    [-7, '-7'],
    ['12.50', '12.50'],
]);

it('writes booleans and null', function () {
    expect(CsvWriter::cell(true))->toBe('true')
        ->and(CsvWriter::cell(false))->toBe('false')
        ->and(CsvWriter::cell(null))->toBe('');
});

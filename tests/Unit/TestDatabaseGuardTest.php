<?php

use Tests\TestCase;

it('accepts only databases whose name ends in _test', function (?string $name, bool $safe) {
    expect(TestCase::isSafeTestDatabase($name))->toBe($safe);
})->with([
    'test db' => ['life3000_test', true],
    'dev db' => ['life3000', false],
    'name merely containing test' => ['life3000_testing_data', false],
    'sqlite memory' => [':memory:', true],
    'empty' => ['', false],
    'null' => [null, false],
]);

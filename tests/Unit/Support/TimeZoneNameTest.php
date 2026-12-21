<?php

use App\Support\TimeZoneName;

it('keeps a current IANA name', function () {
    expect(TimeZoneName::canonical('Asia/Kuala_Lumpur'))->toBe('Asia/Kuala_Lumpur')
        ->and(TimeZoneName::canonical('UTC'))->toBe('UTC');
});

it('maps legacy names browsers report to the current IANA name', function (string $legacy, string $current) {
    expect(TimeZoneName::canonical($legacy))->toBe($current);
})->with([
    ['Asia/Calcutta', 'Asia/Kolkata'],
    ['Asia/Saigon', 'Asia/Ho_Chi_Minh'],
    ['Europe/Kiev', 'Europe/Kyiv'],
    ['Asia/Rangoon', 'Asia/Yangon'],
    ['America/Buenos_Aires', 'America/Argentina/Buenos_Aires'],
]);

it('returns null for an unknown name', function () {
    expect(TimeZoneName::canonical('Mars/Base'))->toBeNull()
        ->and(TimeZoneName::canonical(''))->toBeNull();
});

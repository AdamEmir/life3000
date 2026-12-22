<?php

use App\Modules\Reminders\Data\Reminder;

it('accepts a same-origin path', function () {
    $reminder = new Reminder('a', 'k', 'T', 'B', '/vehicles/5');

    expect($reminder->url)->toBe('/vehicles/5')
        ->and($reminder->subject)->toBe('a')
        ->and($reminder->dueKey)->toBe('k');
});

it('refuses a link to another site or an oversized key', function (string $subject, string $dueKey, string $url) {
    new Reminder($subject, $dueKey, 'T', 'B', $url);
})->with([
    'absolute url' => ['a', 'k', 'https://evil.test'],
    'protocol-relative url' => ['a', 'k', '//evil.test'],
    'relative path' => ['a', 'k', 'vehicles'],
    'empty subject' => ['', 'k', '/x'],
    'long subject' => [str_repeat('x', 101), 'k', '/x'],
    'long due key' => ['a', str_repeat('x', 101), '/x'],
])->throws(InvalidArgumentException::class);

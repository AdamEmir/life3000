<?php

use App\Modules\Reminders\Enums\ReminderKind;
use App\Modules\Reminders\Services\ReminderWindow;
use Carbon\CarbonImmutable;

/**
 * A moment on 22 Dec 2026 at the given local time in Kuala Lumpur.
 */
function klTime(string $time): CarbonImmutable
{
    return CarbonImmutable::parse("2026-12-22 {$time}", 'Asia/Kuala_Lumpur');
}

it('opens event reminders in the daytime only', function (string $time, bool $open) {
    $window = new ReminderWindow('09:00', '21:00', 120);

    expect($window->isOpen(ReminderKind::Event, klTime($time), null))->toBe($open);
})->with([
    ['08:59', false],
    ['09:00', true],
    ['20:59', true],
    ['21:00', false],
    ['03:00', false],
]);

it('opens nudge windows at the chosen time', function (?string $chosen, string $time, bool $open) {
    $window = new ReminderWindow('09:00', '21:00', 120);

    expect($window->isOpen(ReminderKind::Nudge, klTime($time), $chosen))->toBe($open);
})->with([
    ['07:30', '07:29', false],
    ['07:30', '07:30', true],
    ['07:30', '09:29', true],
    ['07:30', '09:30', false],
    ['23:00', '23:59', true],
    ['23:00', '00:00', false],
    [null, '07:30', false],
]);

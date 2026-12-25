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

it('opens events outside quiet hours only', function (string $time, bool $open) {
    $window = new ReminderWindow(120, '22:00', '07:00');

    expect($window->isOpen(ReminderKind::Event, klTime($time), null))->toBe($open);
})->with([
    ['21:59', true],
    ['22:00', false],
    ['03:00', false],
    ['06:59', false],
    ['07:00', true],
]);

it('opens events all day without quiet hours', function (string $time) {
    $window = new ReminderWindow(120);

    expect($window->isOpen(ReminderKind::Event, klTime($time), null))->toBeTrue();
})->with(['00:00', '03:00', '23:59']);

it('handles quiet hours inside one day', function (string $time, bool $open) {
    $window = new ReminderWindow(120, '13:00', '14:00');

    expect($window->isOpen(ReminderKind::Event, klTime($time), null))->toBe($open);
})->with([
    ['12:59', true],
    ['13:00', false],
    ['13:59', false],
    ['14:00', true],
]);

it('opens nudge windows at the chosen time', function (?string $chosen, string $time, bool $open) {
    $window = new ReminderWindow(120);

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

it('trims nudge windows by quiet hours', function (string $chosen, string $time, bool $open) {
    $window = new ReminderWindow(120, '22:00:00', '07:00:00');

    expect($window->isOpen(ReminderKind::Nudge, klTime($time), $chosen))->toBe($open);
})->with([
    ['06:30', '06:30', false],
    ['06:30', '06:59', false],
    ['06:30', '07:00', true],
    ['06:30', '08:29', true],
    ['06:30', '08:30', false],
    ['23:00', '23:00', false],
    ['23:00', '23:59', false],
    ['21:00', '21:59', true],
    ['21:00', '22:00', false],
]);

it('measures quiet hours across midnight', function (string $from, string $until, int $minutes) {
    expect(ReminderWindow::span($from, $until))->toBe($minutes);
})->with([
    ['22:00', '07:00', 540],
    ['13:00', '14:00', 60],
    ['08:00', '04:00', 1200],
    ['22:00:00', '07:00:00', 540],
]);

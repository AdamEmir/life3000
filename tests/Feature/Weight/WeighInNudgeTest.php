<?php

use App\Models\User;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Notifications\ReminderNotification;
use App\Modules\Weight\Reminders\WeighInNudge;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo('2026-12-22 02:00:00'); // 10:00 in Kuala Lumpur
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
});

it('nudges when nothing is logged for the local day', function () {
    $this->travelTo('2026-12-21 23:30:00'); // 07:30 in Kuala Lumpur on the 22nd

    expect(app(WeighInNudge::class)->due($this->user, now()->setTimezone($this->user->timezone)))->toEqual([new Reminder(
        'weigh_in',
        '2026-12-22',
        'Time to weigh in',
        "Log today's weight to keep your trend up to date.",
        '/weight',
    )]);
});

it('stays quiet once today is logged', function () {
    $source = app(WeighInNudge::class);
    $local = now()->setTimezone($this->user->timezone);

    $this->user->weightEntries()->create(['measured_on' => '2026-12-21', 'weight_kg' => 80]);
    expect($source->due($this->user, $local))->toHaveCount(1);

    $this->user->weightEntries()->create(['measured_on' => '2026-12-22', 'weight_kg' => 80]);
    expect($source->due($this->user, $local))->toBe([]);
});

it('nudges at the chosen local time', function () {
    fakeVapid();
    Notification::fake();
    pushDevice($this->user);
    $this->user->reminderPreferences()->create(['type' => 'weigh_in', 'enabled' => true, 'local_time' => '07:30']);

    $this->travelTo('2026-12-21 23:15:00');
    $this->artisan('reminders:dispatch')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travelTo('2026-12-21 23:30:00');
    $this->artisan('reminders:dispatch')->assertSuccessful();
    Notification::assertSentToTimes($this->user, ReminderNotification::class, 1);
    Notification::assertSentTo($this->user, ReminderNotification::class, fn (ReminderNotification $n) => $n->type === 'weigh_in');

    $this->travelTo('2026-12-21 23:45:00');
    $this->artisan('reminders:dispatch')->assertSuccessful();
    Notification::assertSentToTimes($this->user, ReminderNotification::class, 1);
});

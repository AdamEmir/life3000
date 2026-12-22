<?php

use App\Models\User;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Models\SentReminder;
use App\Modules\Reminders\Notifications\ReminderNotification;
use App\Modules\Reminders\Services\ReminderDispatcher;
use App\Modules\Vehicles\Reminders\ServiceDueReminders;
use Illuminate\Support\Facades\Notification;

/**
 * What the service-due source finds for the user at the (travelled) current time.
 *
 * @return list<Reminder>
 */
function serviceReminders(User $user): array
{
    return app(ServiceDueReminders::class)->due($user, now()->setTimezone($user->timezone));
}

beforeEach(function () {
    $this->travelTo('2026-12-22 02:00:00'); // 10:00 in Kuala Lumpur
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
});

it('reminds of a service due soon by date', function () {
    $car = carWithOil($this->user, '2026-12-20', 52000, ['2026-07-10', 50000]);
    $oil = catalogueType('engine_oil');

    expect(serviceReminders($this->user))->toEqual([new Reminder(
        "vehicle:{$car->id}:service:{$oil->id}",
        'due_soon|2027-01-10|60000',
        'Service due soon: Engine oil',
        'Myvi: due by Jan 10, 2027',
        "/vehicles/{$car->id}",
    )]);
});

it('reminds of an overdue service', function () {
    carWithOil($this->user, '2026-12-20', 52000, ['2026-05-01', 50000]);
    $byDate = serviceReminders($this->user);

    expect($byDate)->toHaveCount(1)
        ->and($byDate[0]->dueKey)->toBe('overdue|2026-11-01|60000')
        ->and($byDate[0]->title)->toBe('Service overdue: Engine oil')
        ->and($byDate[0]->body)->toBe('Myvi: was due by Nov 1, 2026');

    $other = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    carWithOil($other, '2026-12-20', 61000, ['2026-10-01', 50000]);
    expect(serviceReminders($other)[0]->body)->toBe('Myvi: was due at 60,000 km');
});

it('says nothing for services that are fine or have no history', function () {
    carWithOil($this->user, '2026-12-20', 51000, ['2026-12-01', 50000]);
    carWithOil($this->user, '2026-12-20', 51000);

    expect(serviceReminders($this->user))->toBe([]);
});

it('never reminds of another user car', function () {
    $other = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    carWithOil($other, '2026-12-20', 61000, ['2026-05-01', 50000]);

    expect(serviceReminders($this->user))->toBe([]);
});

it('summarises several services', function () {
    $car = carWithOil($this->user, '2026-12-20', 52000, ['2026-07-10', 50000]);
    $brakes = catalogueType('brake_fluid');
    $car->schedules()->create(['service_type_id' => $brakes->id, 'interval_km' => 10000, 'interval_months' => 6]);
    $car->serviceRecords()->firstOrFail()->items()->create(['service_type_id' => $brakes->id]);

    $source = app(ServiceDueReminders::class);
    $summary = $source->summary(serviceReminders($this->user));

    expect($summary->url)->toBe("/vehicles/{$car->id}")
        ->and($summary->title)->toBe('Car services need attention')
        ->and($summary->body)->toBe('2 services are due soon or overdue.');

    carWithOil($this->user, '2026-12-20', 52000, ['2026-07-10', 50000], 'Axia');
    expect($source->summary(serviceReminders($this->user))->url)->toBe('/vehicles');
});

it('re-arms after the service is logged', function () {
    fakeVapid();
    Notification::fake();
    pushDevice($this->user);
    $car = carWithOil($this->user, '2026-12-20', 52000, ['2026-07-10', 50000]);
    $dispatcher = app(ReminderDispatcher::class);

    expect($dispatcher->run(now()))->toBe(1)
        ->and($dispatcher->run(now()))->toBe(0);

    $car->serviceRecords()->create(['serviced_on' => '2026-12-22', 'odometer_km' => 52000])
        ->items()->create(['service_type_id' => catalogueType('engine_oil')->id]);
    expect($dispatcher->run(now()))->toBe(0);

    $this->travelTo('2027-06-01 02:00:00'); // due 2027-06-22
    expect($dispatcher->run(now()))->toBe(1);

    Notification::assertSentToTimes($this->user, ReminderNotification::class, 2);
    expect(SentReminder::query()->count())->toBe(2);
});

it('sends overdue after due soon', function () {
    fakeVapid();
    Notification::fake();
    pushDevice($this->user);
    carWithOil($this->user, '2026-12-20', 52000, ['2026-07-10', 50000]);
    $dispatcher = app(ReminderDispatcher::class);

    expect($dispatcher->run(now()))->toBe(1);

    $this->travelTo('2027-01-12 02:00:00');
    expect($dispatcher->run(now()))->toBe(1);

    Notification::assertSentToTimes($this->user, ReminderNotification::class, 2);
});

it('writes the reminder in the user language', function () {
    fakeVapid();
    Notification::fake();
    $this->user->forceFill(['locale' => 'ms'])->save();
    pushDevice($this->user);
    carWithOil($this->user, '2026-12-20', 52000, ['2026-07-10', 50000]);

    app(ReminderDispatcher::class)->run(now());

    Notification::assertSentTo($this->user, ReminderNotification::class,
        fn (ReminderNotification $n) => str_contains($n->reminder->title, trans('Engine oil', [], 'ms')));
});

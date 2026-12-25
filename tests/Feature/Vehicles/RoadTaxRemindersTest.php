<?php

use App\Models\User;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Notifications\InboxNotification;
use App\Modules\Reminders\Notifications\ReminderNotification;
use App\Modules\Reminders\Services\ReminderDispatcher;
use App\Modules\Vehicles\Models\Vehicle;
use App\Modules\Vehicles\Reminders\RoadTaxReminders;
use Illuminate\Support\Facades\Notification;

/**
 * What the road tax source finds for the user at the (travelled) current time.
 *
 * @return list<Reminder>
 */
function roadTaxReminders(User $user): array
{
    return app(RoadTaxReminders::class)->due($user, now()->setTimezone($user->timezone));
}

/** A car "Myvi" (plate "WXY 1234" unless given) with the road tax date. */
function carWithRoadTax(User $user, ?string $expires, ?string $plate = 'WXY 1234'): Vehicle
{
    return Vehicle::factory()->for($user)->create(['name' => 'Myvi', 'plate' => $plate, 'road_tax_expires_on' => $expires]);
}

beforeEach(function () {
    $this->travelTo('2026-12-22 02:00:00'); // 10:00 in Kuala Lumpur
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
});

it('reminds 30 days before', function () {
    $car = carWithRoadTax($this->user, '2027-01-21');

    expect(roadTaxReminders($this->user))->toEqual([new Reminder(
        "vehicle:{$car->id}:road_tax",
        'd30|2027-01-21',
        'Road tax expires in 30 days',
        'Myvi (WXY 1234): expires on Jan 21, 2027',
        "/vehicles/{$car->id}",
    )]);
});

it('reminds in the last week and on the day', function () {
    $car = carWithRoadTax($this->user, '2026-12-29');
    $week = roadTaxReminders($this->user);
    expect($week[0]->dueKey)->toBe('d7|2026-12-29')->and($week[0]->title)->toBe('Road tax expires in 7 days');

    $car->update(['road_tax_expires_on' => '2026-12-23']);
    $tomorrow = roadTaxReminders($this->user);
    expect($tomorrow[0]->dueKey)->toBe('d7|2026-12-23')->and($tomorrow[0]->title)->toBe('Road tax expires tomorrow');

    $car->update(['road_tax_expires_on' => '2026-12-22']);
    $today = roadTaxReminders($this->user);
    expect($today[0]->dueKey)->toBe('d0|2026-12-22')->and($today[0]->title)->toBe('Road tax expires today');
});

it('reminds once after expiry', function () {
    $car = carWithRoadTax($this->user, '2026-12-21');
    $expired = roadTaxReminders($this->user);

    expect($expired)->toHaveCount(1)
        ->and($expired[0]->dueKey)->toBe('expired|2026-12-21')
        ->and($expired[0]->title)->toBe('Road tax expired')
        ->and($expired[0]->body)->toBe('Myvi (WXY 1234): expired on Dec 21, 2026. Renew it and update the date.');

    $car->update(['road_tax_expires_on' => '2026-11-22']);
    expect(roadTaxReminders($this->user)[0]->dueKey)->toBe('expired|2026-11-22');

    $car->update(['road_tax_expires_on' => '2026-11-21']);
    expect(roadTaxReminders($this->user))->toBe([]);
});

it('says nothing without a date or far ahead', function () {
    $car = carWithRoadTax($this->user, null);
    expect(roadTaxReminders($this->user))->toBe([]);

    $car->update(['road_tax_expires_on' => '2027-01-22']);
    expect(roadTaxReminders($this->user))->toBe([]);
});

it('leaves out a missing plate', function () {
    carWithRoadTax($this->user, '2027-01-21', null);

    expect(roadTaxReminders($this->user)[0]->body)->toBe('Myvi: expires on Jan 21, 2027');
});

it("uses the user's local day", function () {
    $this->travelTo('2026-12-21 16:30:00'); // 00:30 on Dec 22 in Kuala Lumpur
    carWithRoadTax($this->user, '2026-12-22');

    expect(roadTaxReminders($this->user)[0]->dueKey)->toBe('d0|2026-12-22');
});

it("never reminds of another user's car", function () {
    $other = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    carWithRoadTax($other, '2026-12-29');

    expect(roadTaxReminders($this->user))->toBe([]);
});

it('sends only the current stage for a date entered late', function () {
    fakeVapid();
    Notification::fake();
    pushDevice($this->user);
    $car = carWithRoadTax($this->user, '2026-12-27');

    expect(app(ReminderDispatcher::class)->run(now()))->toBe(1)
        ->and(sentLog())->toBe([[$this->user->id, 'road_tax', "vehicle:{$car->id}:road_tax", 'd7|2026-12-27']]);
});

it('sends each stage once and re-arms after renewal', function () {
    fakeVapid();
    Notification::fake();
    pushDevice($this->user);
    $car = carWithRoadTax($this->user, '2027-01-21');
    $dispatcher = app(ReminderDispatcher::class);

    expect($dispatcher->run(now()))->toBe(1)
        ->and($dispatcher->run(now()))->toBe(0);

    $this->travelTo('2027-01-14 02:00:00');
    expect($dispatcher->run(now()))->toBe(1);

    $car->update(['road_tax_expires_on' => '2028-01-21']);
    $this->travelTo('2027-01-21 02:00:00');
    expect($dispatcher->run(now()))->toBe(0);

    $this->travelTo('2027-12-22 02:00:00');
    expect($dispatcher->run(now()))->toBe(1)
        ->and(sentLog()[2][3])->toBe('d30|2028-01-21');
});

it('combines several cars into one reminder', function () {
    fakeVapid();
    Notification::fake();
    pushDevice($this->user);
    carWithRoadTax($this->user, '2026-12-29');
    carWithRoadTax($this->user, '2026-12-29');

    app(ReminderDispatcher::class)->run(now());

    Notification::assertSentToTimes($this->user, InboxNotification::class, 1);
    Notification::assertSentTo($this->user, InboxNotification::class, fn (InboxNotification $n) => $n->reminder->title === 'Road tax needs attention'
        && $n->reminder->body === '2 cars have road tax expiring soon or expired.'
        && $n->reminder->url === '/vehicles');
});

it('reaches the bell of a user without a device', function () {
    fakeVapid();
    Notification::fake();
    carWithRoadTax($this->user, '2026-12-29');

    app(ReminderDispatcher::class)->run(now());

    Notification::assertSentToTimes($this->user, InboxNotification::class, 1);
    Notification::assertNotSentTo($this->user, ReminderNotification::class);
});

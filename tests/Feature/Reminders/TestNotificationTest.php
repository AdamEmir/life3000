<?php

use App\Models\User;
use App\Modules\Reminders\Notifications\InboxNotification;
use App\Modules\Reminders\Notifications\ReminderNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->withoutVite();
    fakeVapid();
    Notification::fake();
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
});

it('sends a test notification', function () {
    pushDevice($this->user);

    $this->actingAs($this->user)->from('/settings/notifications')
        ->post(route('notifications.test'))
        ->assertRedirect('/settings/notifications');

    Notification::assertSentTo($this->user, ReminderNotification::class,
        fn (ReminderNotification $n) => $n->type === 'test'
            && $n->reminder->url === '/settings/notifications'
            && $n->ttl === 600);
});

it('never puts the test push in the bell', function () {
    pushDevice($this->user);

    $this->actingAs($this->user)->post(route('notifications.test'));

    Notification::assertNotSentTo($this->user, InboxNotification::class);
});

it('asks for a device first', function () {
    $this->actingAs($this->user)->postJson(route('notifications.test'))
        ->assertUnprocessable()->assertJsonValidationErrors('test');

    Notification::assertNothingSent();
});

it('limits test notifications', function () {
    pushDevice($this->user);
    $this->actingAs($this->user);

    foreach (range(1, 5) as $_) {
        $this->postJson(route('notifications.test'))->assertRedirect();
    }

    $this->postJson(route('notifications.test'))->assertUnprocessable()->assertJsonValidationErrors('test');
    expect($this->postJson(route('notifications.test'))->json('errors.test.0'))->toContain('Try again');

    Notification::assertSentToTimes($this->user, ReminderNotification::class, 5);

    $this->travel(11)->minutes();
    $this->postJson(route('notifications.test'))->assertRedirect();
});

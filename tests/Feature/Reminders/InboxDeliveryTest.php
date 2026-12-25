<?php

use App\Models\User;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Enums\ReminderKind;
use App\Modules\Reminders\Models\InboxItem;
use App\Modules\Reminders\Notifications\InboxNotification;
use App\Modules\Reminders\Notifications\ReminderNotification;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\FakeReminderSource;

beforeEach(function () {
    config(['reminders.sources' => [FakeReminderSource::class]]);
    FakeReminderSource::reset();
    fakeVapid();
    Notification::fake();
    $this->travelTo('2026-12-22 02:00:00'); // 10:00 in Kuala Lumpur
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    pushDevice($this->user);
});

it('puts an event in the bell and pushes it', function () {
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(1);

    Notification::assertSentTo($this->user, InboxNotification::class,
        fn (InboxNotification $n, array $channels) => $channels === ['database']
            && $n->type === 'fake'
            && $n->reminder->title === 'Title');
    Notification::assertSentToTimes($this->user, ReminderNotification::class, 1);
});

it('puts an event in the bell for a user without a device', function () {
    $other = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(2);

    Notification::assertSentToTimes($other, InboxNotification::class, 1);
    Notification::assertNotSentTo($other, ReminderNotification::class);
    expect(sentLog())->toContain([$other->id, 'fake', 'a', 'k1']);
});

it('keeps nudges out of the bell', function () {
    FakeReminderSource::$kind = ReminderKind::Nudge;
    FakeReminderSource::$defaultEnabled = true;
    FakeReminderSource::$defaultTime = '10:00';
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(1);

    Notification::assertSentToTimes($this->user, ReminderNotification::class, 1);
    Notification::assertNotSentTo($this->user, InboxNotification::class);
});

it('skips nudges for users who cannot get a push', function () {
    FakeReminderSource::$kind = ReminderKind::Nudge;
    FakeReminderSource::$defaultEnabled = true;
    FakeReminderSource::$defaultTime = '10:00';
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    $this->user->pushSubscriptions()->delete();

    expect(dispatchReminders())->toBe(0)
        ->and(sentLog())->toBe([]);

    pushDevice($this->user);
    config(['webpush.vapid.public_key' => '', 'webpush.vapid.private_key' => '']);

    expect(dispatchReminders())->toBe(0)
        ->and(sentLog())->toBe([]);
    Notification::assertNothingSent();
});

it('sends to the bell only without VAPID keys', function () {
    config(['webpush.vapid.public_key' => '', 'webpush.vapid.private_key' => '']);
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(1);

    Notification::assertSentToTimes($this->user, InboxNotification::class, 1);
    Notification::assertNotSentTo($this->user, ReminderNotification::class);

    $this->artisan('reminders:dispatch')
        ->expectsOutputToContain('Reminders go to the in-app list only.')
        ->expectsOutputToContain('Sent 0 reminder notifications.')
        ->assertExitCode(0);
});

it('gives a disabled account no push and no bell row', function () {
    $this->user->forceFill(['disabled_at' => now()])->save();
    $noDevice = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur', 'disabled_at' => now()]);
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(0);

    Notification::assertNothingSent();
    expect(sentLog())->toBe([]);
});

it('writes the bell row together with the claim and the push job', function () {
    Notification::swap(new ChannelManager(app()));
    config(['queue.default' => 'database']);
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(1)
        ->and(DB::table('notifications')->count())->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(1)
        ->and(sentLog())->toHaveCount(1);

    $row = DB::table('notifications')->first();
    expect($row->type)->toBe('fake')
        ->and(json_decode($row->data, true))->toEqual(['subject' => 'a', 'title' => 'Title', 'body' => 'Body', 'url' => '/x']);
});

it('rolls the bell row back when the push job cannot be queued', function () {
    Exceptions::fake();
    Notification::swap(new ChannelManager(app()));
    config(['queue.default' => 'database', 'queue.connections.database.table' => 'missing_jobs']);
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(0)
        ->and(DB::table('notifications')->count())->toBe(0)
        ->and(sentLog())->toBe([]);
    Exceptions::assertReported(QueryException::class);
});

it('prunes bell items after 90 days', function () {
    $events = collect(app(Schedule::class)->events());
    $prune = $events->first(fn (Event $event) => str_contains((string) $event->command, 'model:prune'));

    expect($prune?->command)->toContain('InboxItem');

    foreach ([91, 89] as $days) {
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(), 'type' => 'fake', 'notifiable_type' => $this->user->getMorphClass(),
            'notifiable_id' => $this->user->id, 'data' => '{}', 'created_at' => now()->subDays($days), 'updated_at' => now()->subDays($days),
        ]);
    }

    $this->artisan('model:prune', ['--model' => [InboxItem::class]])->assertExitCode(0);

    expect(DB::table('notifications')->count())->toBe(1)
        ->and(InboxItem::query()->first()->created_at->gt(now()->subDays(90)))->toBeTrue();
});

it('removes the bell with the account', function () {
    foreach (range(1, 2) as $i) {
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(), 'type' => 'fake', 'notifiable_type' => $this->user->getMorphClass(),
            'notifiable_id' => $this->user->id, 'data' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $this->user->delete();

    expect(DB::table('notifications')->count())->toBe(0);
});

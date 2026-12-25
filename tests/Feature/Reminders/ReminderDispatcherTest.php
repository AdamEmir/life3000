<?php

use App\Models\User;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Enums\ReminderKind;
use App\Modules\Reminders\Models\ReminderPreference;
use App\Modules\Reminders\Models\SentReminder;
use App\Modules\Reminders\Notifications\ReminderNotification;
use App\Modules\Reminders\Services\ReminderDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Tests\Support\FakeReminderSource;

/**
 * Run the dispatcher at the (travelled) current time.
 */
function dispatchReminders(): int
{
    return app(ReminderDispatcher::class)->run(CarbonImmutable::now());
}

/**
 * The send-once log as [user_id, type, subject, due_key] rows, oldest first.
 *
 * @return list<array{0: int, 1: string, 2: string, 3: string}>
 */
function sentLog(): array
{
    return SentReminder::query()->orderBy('id')->get()
        ->map(fn (SentReminder $row) => [$row->user_id, $row->type, $row->subject, $row->due_key])
        ->all();
}

beforeEach(function () {
    config(['reminders.sources' => [FakeReminderSource::class]]);
    FakeReminderSource::reset();
    fakeVapid();
    Notification::fake();
    $this->travelTo('2026-12-22 02:00:00'); // 10:00 in Kuala Lumpur
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    pushDevice($this->user);
});

it('sends a due reminder once', function () {
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(1);

    Notification::assertSentToTimes($this->user, ReminderNotification::class, 1);
    Notification::assertSentTo($this->user, ReminderNotification::class, fn (ReminderNotification $n) => $n->type === 'fake'
        && $n->reminder->title === 'Title'
        && $n->ttl === 86400);
    expect(sentLog())->toBe([[$this->user->id, 'fake', 'a', 'k1']]);

    expect(dispatchReminders())->toBe(0);

    Notification::assertSentToTimes($this->user, ReminderNotification::class, 1);
    expect(sentLog())->toHaveCount(1);
});

it('sends again when the due key changes', function () {
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];
    dispatchReminders();

    FakeReminderSource::$due = [new Reminder('a', 'k2', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(1);
    Notification::assertSentToTimes($this->user, ReminderNotification::class, 2);
    expect(sentLog())->toBe([
        [$this->user->id, 'fake', 'a', 'k1'],
        [$this->user->id, 'fake', 'a', 'k2'],
    ]);
});

it('skips a reminder another run already claimed', function () {
    SentReminder::factory()->for($this->user)->create(['type' => 'fake', 'subject' => 'a', 'due_key' => 'k1']);
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(0);
    Notification::assertNothingSent();
    expect(sentLog())->toHaveCount(1);
});

it('sends one summary for several new reminders', function () {
    SentReminder::factory()->for($this->user)->create(['type' => 'fake', 'subject' => 'b', 'due_key' => 'k1']);
    FakeReminderSource::$due = [
        new Reminder('a', 'k1', 'A', 'Body', '/x'),
        new Reminder('b', 'k1', 'B', 'Body', '/x'),
        new Reminder('c', 'k1', 'C', 'Body', '/x'),
    ];

    expect(dispatchReminders())->toBe(1);

    Notification::assertSentToTimes($this->user, ReminderNotification::class, 1);
    Notification::assertSentTo($this->user, ReminderNotification::class, fn (ReminderNotification $n) => $n->reminder->title === '2 things');
    expect(sentLog())->toHaveCount(3);
});

it('sends a single new reminder as itself when the other was already claimed', function () {
    SentReminder::factory()->for($this->user)->create(['type' => 'fake', 'subject' => 'a', 'due_key' => 'k1']);
    FakeReminderSource::$due = [
        new Reminder('a', 'k1', 'A', 'Body', '/x'),
        new Reminder('b', 'k1', 'B', 'Body', '/x'),
    ];

    expect(dispatchReminders())->toBe(1);

    Notification::assertSentToTimes($this->user, ReminderNotification::class, 1);
    Notification::assertSentTo($this->user, ReminderNotification::class, fn (ReminderNotification $n) => $n->reminder->title === 'B'
        && $n->reminder->subject === 'b');
    expect(sentLog())->toHaveCount(2);
});

it('rolls the claim back when queueing fails', function () {
    Exceptions::fake();
    FakeReminderSource::$due = [
        new Reminder('a', 'k1', 'A', 'Body', '/x'),
        new Reminder('b', 'k1', 'B', 'Body', '/x'),
    ];
    FakeReminderSource::$failSummary = true;

    expect(dispatchReminders())->toBe(0);
    Notification::assertNothingSent();
    expect(sentLog())->toBe([]);
    Exceptions::assertReported(RuntimeException::class);

    FakeReminderSource::$failSummary = false;

    expect(dispatchReminders())->toBe(1);
    Notification::assertSentTo($this->user, ReminderNotification::class, fn (ReminderNotification $n) => $n->reminder->title === '2 things');
    expect(sentLog())->toHaveCount(2);
});

it('queues the notification on the database queue together with the claim', function () {
    Notification::swap(new ChannelManager(app()));
    config(['queue.default' => 'database']);
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(1)
        ->and(sentLog())->toHaveCount(1);
});

it('rolls the claim back when the queue insert fails', function () {
    Exceptions::fake();
    Notification::swap(new ChannelManager(app()));
    config(['queue.default' => 'database', 'queue.connections.database.table' => 'missing_jobs']);
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(0)
        ->and(sentLog())->toBe([]);
    Exceptions::assertReported(QueryException::class);
});

it('skips a type that is off and events in quiet hours', function () {
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];
    $preference = ReminderPreference::factory()->for($this->user)->create(['type' => 'fake', 'enabled' => false]);

    expect(dispatchReminders())->toBe(0)
        ->and(sentLog())->toBe([]);

    $preference->update(['enabled' => true]);
    $this->travelTo('2026-12-22 14:00:00'); // 22:00 in Kuala Lumpur

    expect(dispatchReminders())->toBe(0)
        ->and(sentLog())->toBe([]);

    $this->travelTo('2026-12-21 23:00:00'); // 07:00 in Kuala Lumpur

    expect(dispatchReminders())->toBe(1)
        ->and(sentLog())->toBe([[$this->user->id, 'fake', 'a', 'k1']]);
    Notification::assertSentToTimes($this->user, ReminderNotification::class, 1);
});

it('holds events during quiet hours and sends them when they end', function () {
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    $this->travelTo('2026-12-21 22:30:00'); // 06:30 in Kuala Lumpur

    expect(dispatchReminders())->toBe(0)
        ->and(sentLog())->toBe([]);

    $this->travelTo('2026-12-21 23:00:00'); // 07:00 in Kuala Lumpur

    expect(dispatchReminders())->toBe(1);
});

it('sends events at any hour with quiet hours off', function () {
    $this->user->forceFill(['quiet_from' => null, 'quiet_until' => null])->save();
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    $this->travelTo('2026-12-21 19:00:00'); // 03:00 in Kuala Lumpur

    expect(dispatchReminders())->toBe(1);
});

it('sends a nudge late when its window starts in quiet hours', function () {
    FakeReminderSource::$kind = ReminderKind::Nudge;
    FakeReminderSource::$defaultEnabled = true;
    FakeReminderSource::$defaultTime = '06:30';
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    $this->travelTo('2026-12-21 22:30:00'); // 06:30 in Kuala Lumpur

    expect(dispatchReminders())->toBe(0);

    $this->travelTo('2026-12-21 23:00:00'); // 07:00 in Kuala Lumpur

    expect(dispatchReminders())->toBe(1);
});

it('skips a nudge whose window lies inside quiet hours', function () {
    FakeReminderSource::$kind = ReminderKind::Nudge;
    FakeReminderSource::$defaultEnabled = true;
    FakeReminderSource::$defaultTime = '23:00';
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    $this->travelTo('2026-12-22 15:00:00'); // 23:00 in Kuala Lumpur
    expect(dispatchReminders())->toBe(0);

    $this->travelTo('2026-12-22 15:45:00'); // 23:45 in Kuala Lumpur
    expect(dispatchReminders())->toBe(0)
        ->and(sentLog())->toBe([]);
});

it("applies quiet hours in the user's own time zone", function () {
    ReminderPreference::factory()->for($this->user)->create(['type' => 'fake', 'enabled' => false]);
    $newYork = User::factory()->create(['timezone' => 'America/New_York']);
    pushDevice($newYork);
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    $this->travelTo('2026-12-22 11:45:00'); // 06:45 in New York
    expect(dispatchReminders())->toBe(0);

    $this->travelTo('2026-12-22 12:00:00'); // 07:00 in New York
    expect(dispatchReminders())->toBe(1);
    Notification::assertSentToTimes($newYork, ReminderNotification::class, 1);
    Notification::assertNothingSentTo($this->user);
});

it('opens nudges at the user local time', function () {
    FakeReminderSource::$kind = ReminderKind::Nudge;
    FakeReminderSource::$defaultEnabled = true;
    FakeReminderSource::$defaultTime = '07:30';
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];
    $newYork = User::factory()->create(['timezone' => 'America/New_York']);
    pushDevice($newYork);

    $this->travelTo('2026-12-21 23:15:00'); // 07:15 in Kuala Lumpur
    expect(dispatchReminders())->toBe(0);

    $this->travelTo('2026-12-21 23:30:00'); // 07:30 in Kuala Lumpur
    expect(dispatchReminders())->toBe(1);
    Notification::assertSentToTimes($this->user, ReminderNotification::class, 1);
    Notification::assertNothingSentTo($newYork);

    $this->travelTo('2026-12-22 12:15:00'); // 07:15 in New York
    expect(dispatchReminders())->toBe(0);

    $this->travelTo('2026-12-22 12:30:00'); // 07:30 in New York
    expect(dispatchReminders())->toBe(1);
    Notification::assertSentToTimes($newYork, ReminderNotification::class, 1);
});

it('keeps going when one user fails', function () {
    Exceptions::fake();
    DB::table('users')->where('id', $this->user->id)->update(['timezone' => 'Mars/Base']);
    $fine = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    pushDevice($fine);
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(1);

    Notification::assertSentToTimes($fine, ReminderNotification::class, 1);
    Notification::assertNothingSentTo($this->user);
    Exceptions::assertReportedCount(1);
});

it('keeps sending other sources when one source fails', function () {
    Exceptions::fake();
    $broken = new class extends FakeReminderSource
    {
        public function type(): string
        {
            return 'broken';
        }

        public function due(User $user, CarbonImmutable $localNow): array
        {
            throw new RuntimeException('Source failed.');
        }
    };
    config(['reminders.sources' => [$broken::class, FakeReminderSource::class]]);
    $other = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    pushDevice($other);
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(2)
        ->and(sentLog())->toBe([
            [$this->user->id, 'fake', 'a', 'k1'],
            [$other->id, 'fake', 'a', 'k1'],
        ]);
    Notification::assertSentToTimes($this->user, ReminderNotification::class, 1);
    Notification::assertSentToTimes($other, ReminderNotification::class, 1);
    Exceptions::assertReportedCount(2);
});

it('fails once and loudly on a bad source list', function () {
    Exceptions::fake();
    config(['reminders.sources' => [stdClass::class]]);
    pushDevice(User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']));

    expect(fn () => dispatchReminders())->toThrow(LogicException::class)
        ->and(fn () => $this->artisan('reminders:dispatch')->run())->toThrow(LogicException::class);
    Exceptions::assertNothingReported();
});

it('builds reminders in the user language', function () {
    $this->user->update(['locale' => 'ms']);
    FakeReminderSource::$due = fn () => [new Reminder('a', 'k1', __('Engine oil'), 'B', '/x')];

    dispatchReminders();

    $malay = trans('Engine oil', [], 'ms');
    expect($malay)->not->toBe('Engine oil')
        ->and(app()->getLocale())->toBe('en');
    Notification::assertSentTo($this->user, ReminderNotification::class, fn (ReminderNotification $n) => $n->reminder->title === $malay);
});

it('does nothing without VAPID keys', function () {
    config(['webpush.vapid.public_key' => '', 'webpush.vapid.private_key' => '']);
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(0)
        ->and(sentLog())->toBe([]);
    $this->artisan('reminders:dispatch')
        ->expectsOutputToContain('not configured')
        ->assertExitCode(0);
    Notification::assertNothingSent();

    fakeVapid();

    $this->artisan('reminders:dispatch')
        ->expectsOutput('Queued 1 reminder notifications.')
        ->assertExitCode(0);
});

it('runs every fifteen minutes and prunes the log', function () {
    $events = collect(app(Schedule::class)->events());
    $dispatch = $events->first(fn (Event $event) => str_contains((string) $event->command, 'reminders:dispatch'));
    $prune = $events->first(fn (Event $event) => str_contains((string) $event->command, 'model:prune'));

    expect($dispatch?->expression)->toBe('*/15 * * * *')
        ->and($prune?->command)->toContain('SentReminder');

    SentReminder::factory()->for($this->user)->create(['created_at' => now()->subDays(366)]);
    $recent = SentReminder::factory()->for($this->user)->create(['created_at' => now()->subDays(10)]);

    $this->artisan('model:prune', ['--model' => [SentReminder::class]])->assertExitCode(0);

    expect(SentReminder::query()->pluck('id')->all())->toBe([$recent->id]);
});

it('sends nothing to a disabled account', function () {
    $this->user->forceFill(['disabled_at' => now()])->save();
    FakeReminderSource::$due = [new Reminder('a', 'k1', 'Title', 'Body', '/x')];

    expect(dispatchReminders())->toBe(0);

    Notification::assertNothingSent();
    expect(sentLog())->toBe([]);
});

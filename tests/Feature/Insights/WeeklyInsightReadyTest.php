<?php

use App\Models\User;
use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Insights\Models\Insight;
use App\Modules\Insights\Reminders\WeeklyInsightReady;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Enums\ReminderKind;
use App\Modules\Reminders\Notifications\ReminderNotification;
use App\Modules\Reminders\Services\ReminderDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo('2026-12-22 02:00:00'); // Tuesday 10:00 in Kuala Lumpur
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    $this->source = app(WeeklyInsightReady::class);
});

/**
 * What the source finds due for the user now, in the user's time zone.
 *
 * @return list<Reminder>
 */
function dueInsights(User $user): array
{
    return app(WeeklyInsightReady::class)->due($user, CarbonImmutable::now($user->timezone));
}

/**
 * A ready insight of the user for the week starting $periodStart, last changed at $updatedAt.
 */
function readyInsight(User $user, string $periodStart, CarbonImmutable $updatedAt, string $headline = 'Protein was short'): Insight
{
    return Insight::factory()->for($user)->ready($headline)->create([
        'period_start' => $periodStart,
        'period_end' => CarbonImmutable::parse($periodStart)->addDays(6)->toDateString(),
        'updated_at' => $updatedAt,
    ]);
}

it('announces a ready insight', function () {
    $insight = readyInsight($this->user, '2026-12-14', now()->subDay());

    expect(dueInsights($this->user))->toEqual([
        new Reminder("insight:{$insight->id}", '2026-12-14', 'Your weekly insight is ready', "Tap to read this week's summary.", '/insights'),
    ]);

    $insight->forceFill(['updated_at' => now()->subHours(71)])->save();

    expect(dueInsights($this->user))->toHaveCount(1);
});

it('keeps the model text off the lock screen', function () {
    fakeVapid();
    Notification::fake();
    pushDevice($this->user);
    readyInsight($this->user, '2026-12-14', now()->subHour(), 'SECRET-HEADLINE');

    expect(app(ReminderDispatcher::class)->run(CarbonImmutable::now()))->toBe(1);

    Notification::assertSentTo($this->user, ReminderNotification::class, fn (ReminderNotification $n) => $n->reminder->title === 'Your weekly insight is ready'
        && $n->reminder->body === "Tap to read this week's summary."
        && ! str_contains($n->reminder->title.$n->reminder->body, 'SECRET-HEADLINE'));
});

it('lists the newest first and sums several up as the newest', function () {
    $older = readyInsight($this->user, '2026-12-07', now()->subDays(2), 'Older');
    $newer = readyInsight($this->user, '2026-12-14', now()->subDay(), 'Newer');

    $due = dueInsights($this->user);

    expect(array_map(fn (Reminder $reminder) => $reminder->subject, $due))->toBe(["insight:{$newer->id}", "insight:{$older->id}"])
        ->and($this->source->summary($due))->toBe($due[0]);
});

it('stays quiet for old, unfinished or other users insights', function () {
    $insight = readyInsight($this->user, '2026-12-14', now()->subDays(4));
    expect(dueInsights($this->user))->toBe([]);

    $insight->forceFill(['updated_at' => now()->subHours(73)])->save();
    expect(dueInsights($this->user))->toBe([]);

    $insight->forceFill(['updated_at' => now()->subHour(), 'status' => GenerationStatus::Pending])->save();
    expect(dueInsights($this->user))->toBe([]);

    $insight->forceFill(['status' => GenerationStatus::Failed])->save();
    expect(dueInsights($this->user))->toBe([]);

    $other = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    readyInsight($other, '2026-12-14', now()->subHour());
    expect(dueInsights($this->user))->toBe([])
        ->and(dueInsights($other))->toHaveCount(1);
});

it('pushes once through the dispatcher', function () {
    fakeVapid();
    Notification::fake();
    pushDevice($this->user);
    $insight = readyInsight($this->user, '2026-12-14', now()->subHour());

    expect(app(ReminderDispatcher::class)->run(CarbonImmutable::now()))->toBe(1);

    Notification::assertSentToTimes($this->user, ReminderNotification::class, 1);
    Notification::assertSentTo($this->user, ReminderNotification::class, fn (ReminderNotification $n) => $n->type === 'weekly_insight'
        && $n->reminder->subject === "insight:{$insight->id}"
        && $n->reminder->body === "Tap to read this week's summary.");

    expect(app(ReminderDispatcher::class)->run(CarbonImmutable::now()))->toBe(0);
    Notification::assertSentToTimes($this->user, ReminderNotification::class, 1);
});

it('is listed in Settings with the other reminders', function () {
    expect(collect(config('reminders.sources'))->last())->toBe(WeeklyInsightReady::class)
        ->and($this->source->type())->toBe('weekly_insight')
        ->and($this->source->kind())->toBe(ReminderKind::Event)
        ->and($this->source->label())->toBe('Weekly insight')
        ->and($this->source->description())->toBe('When your weekly insight is ready, on Monday mornings.')
        ->and($this->source->defaultEnabled())->toBeTrue()
        ->and($this->source->defaultTime())->toBeNull();
});

<?php

use App\Models\User;
use App\Modules\Profile\Models\Profile;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Enums\ReminderKind;
use App\Modules\Reminders\Models\ReminderPreference;
use App\Modules\Reminders\Notifications\InboxNotification;
use App\Modules\Reminders\Notifications\ReminderNotification;
use App\Modules\Water\Models\WaterLog;
use App\Modules\Water\Reminders\WaterNudge;
use App\Modules\Weight\Models\WeightEntry;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-12-25 07:00:00'); // 15:00 in Kuala Lumpur
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    WeightEntry::factory()->for($this->user)->create(['measured_on' => '2026-12-20', 'weight_kg' => 80]); // goal 2,750 ml
});

function nudgeDue(User $user): array
{
    return app(WaterNudge::class)->due($user->fresh(), now()->setTimezone($user->timezone));
}

function drink(User $user, int $glasses, string $date = '2026-12-25'): void
{
    WaterLog::factory()->for($user)->count($glasses)->create(['drunk_on' => $date]);
}

it('nudges when under half the goal', function () {
    drink($this->user, 5);

    expect(nudgeDue($this->user))->toEqual([new Reminder(
        'water',
        '2026-12-25',
        'Time for some water',
        "You're behind on water today — have a glass.",
        '/dashboard',
    )]);
});

it('stays quiet at half the goal', function () {
    Profile::factory()->for($this->user)->create(['water_goal_ml' => 3000]);
    drink($this->user, 6);

    expect(nudgeDue($this->user))->toBe([]);
});

it('counts only the local day', function () {
    drink($this->user, 10, '2026-12-24');

    expect(nudgeDue($this->user))->toHaveCount(1);
});

it('uses the user\'s local day, not the UTC date', function () {
    // 17:00 UTC on the 25th is 06:00 on the 26th in Auckland (UTC+13 in December).
    $this->travelTo('2026-12-25 17:00:00');
    $user = User::factory()->create(['timezone' => 'Pacific/Auckland']);
    WeightEntry::factory()->for($user)->create(['measured_on' => '2026-12-20', 'weight_kg' => 80]);
    drink($user, 10, '2026-12-25'); // yesterday locally: must not count

    expect(nudgeDue($user))->toHaveCount(1)
        ->and(nudgeDue($user)[0]->dueKey)->toBe('2026-12-26');

    drink($user, 6, '2026-12-26'); // today locally: more than half the goal
    expect(nudgeDue($user))->toBe([]);
});

it('uses the default goal without a weight', function () {
    $user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    drink($user, 3);
    expect(nudgeDue($user))->toHaveCount(1);

    drink($user, 1);
    expect(nudgeDue($user))->toBe([]);
});

it('is an opt-in afternoon nudge', function () {
    $source = app(WaterNudge::class);
    expect($source->type())->toBe('water')
        ->and($source->kind())->toBe(ReminderKind::Nudge)
        ->and($source->defaultEnabled())->toBeFalse()
        ->and($source->defaultTime())->toBe('15:00');

    $this->withoutVite();
    $this->actingAs($this->user)->get(route('notifications.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('reminders', fn ($reminders) => collect($reminders)->contains('type', 'water')));
});

it('nudges once at the chosen time', function () {
    config(['reminders.sources' => [WaterNudge::class]]);
    fakeVapid();
    Notification::fake();
    pushDevice($this->user);
    ReminderPreference::factory()->create(['user_id' => $this->user->id, 'type' => 'water', 'enabled' => true, 'local_time' => '15:00']);

    $this->travelTo('2026-12-25 06:45:00');
    dispatchReminders();
    Notification::assertNothingSent();

    $this->travelTo('2026-12-25 07:00:00');
    dispatchReminders();
    Notification::assertSentToTimes($this->user, ReminderNotification::class, 1);
    Notification::assertNotSentTo($this->user, InboxNotification::class);
    Notification::assertSentTo($this->user, ReminderNotification::class, fn ($n) => $n->type === 'water');

    $this->travelTo('2026-12-25 07:15:00');
    dispatchReminders();
    Notification::assertSentToTimes($this->user, ReminderNotification::class, 1);
});

it('sends no water nudge to a disabled account', function () {
    config(['reminders.sources' => [WaterNudge::class]]);
    fakeVapid();
    Notification::fake();
    pushDevice($this->user);
    $this->user->forceFill(['disabled_at' => now()])->save();
    ReminderPreference::factory()->create(['user_id' => $this->user->id, 'type' => 'water', 'enabled' => true, 'local_time' => '15:00']);

    dispatchReminders();

    Notification::assertNothingSent();
});

<?php

use App\Models\User;
use App\Modules\Reminders\Data\ReminderChoice;
use App\Modules\Reminders\Enums\ReminderKind;
use App\Modules\Reminders\Models\ReminderPreference;
use App\Modules\Reminders\Services\ReminderPreferences;
use Illuminate\Support\Facades\Notification;
use Tests\Support\FakeReminderSource;

beforeEach(function () {
    config(['reminders.sources' => [FakeReminderSource::class]]);
    FakeReminderSource::reset();
    fakeVapid();
    Notification::fake();
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    pushDevice($this->user);
});

it('uses the source defaults without a saved choice', function () {
    $preferences = app(ReminderPreferences::class);

    expect($preferences->resolve($this->user))->toEqual(['fake' => new ReminderChoice(true, null)]);

    FakeReminderSource::$kind = ReminderKind::Nudge;
    FakeReminderSource::$defaultEnabled = false;
    FakeReminderSource::$defaultTime = '07:00';

    expect($preferences->resolve($this->user))->toEqual(['fake' => new ReminderChoice(false, '07:00')]);
});

it('saves a choice per type', function () {
    FakeReminderSource::$kind = ReminderKind::Nudge;
    $preferences = app(ReminderPreferences::class);

    $preferences->save($this->user, [
        'fake' => ['enabled' => true, 'time' => '07:30'],
        'other' => ['enabled' => false, 'time' => null],
    ]);

    $row = ReminderPreference::query()->sole();
    expect($row->user_id)->toBe($this->user->id)
        ->and($row->type)->toBe('fake')
        ->and($row->enabled)->toBeTrue()
        ->and($row->local_time)->toBe('07:30')
        ->and($preferences->resolve($this->user))->toEqual(['fake' => new ReminderChoice(true, '07:30')]);

    $preferences->save($this->user, ['fake' => ['enabled' => false, 'time' => '08:15']]);

    $again = ReminderPreference::query()->sole();
    expect($again->id)->toBe($row->id)
        ->and($again->enabled)->toBeFalse()
        ->and($again->local_time)->toBe('08:15')
        ->and($preferences->resolve($this->user))->toEqual(['fake' => new ReminderChoice(false, '08:15')]);
});

it('stores no time for an event type', function () {
    app(ReminderPreferences::class)->save($this->user, ['fake' => ['enabled' => true, 'time' => '07:30']]);

    expect(ReminderPreference::query()->sole()->local_time)->toBeNull();
});

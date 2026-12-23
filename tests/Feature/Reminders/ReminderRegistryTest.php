<?php

use App\Modules\Reminders\Services\ReminderRegistry;
use Illuminate\Support\Facades\Notification;
use Tests\Support\BadTypeReminderSource;
use Tests\Support\FakeReminderSource;

beforeEach(function () {
    config(['reminders.sources' => [FakeReminderSource::class]]);
    FakeReminderSource::reset();
    fakeVapid();
    Notification::fake();
});

it('lists sources in config order and finds them by type', function () {
    $other = new class extends FakeReminderSource
    {
        public function type(): string
        {
            return 'other';
        }
    };
    config(['reminders.sources' => [$other::class, FakeReminderSource::class]]);

    $registry = app(ReminderRegistry::class);

    expect(array_map(fn ($source) => $source->type(), $registry->all()))->toBe(['other', 'fake'])
        ->and($registry->find('fake'))->toBeInstanceOf(FakeReminderSource::class)
        ->and($registry->find('nope'))->toBeNull();
});

it('refuses a bad source list', function (array $sources) {
    config(['reminders.sources' => $sources]);

    expect(fn () => app(ReminderRegistry::class)->all())->toThrow(LogicException::class);
})->with([
    'not a source' => [[stdClass::class]],
    'duplicate type' => [[FakeReminderSource::class, FakeReminderSource::class]],
    'bad type key' => [[BadTypeReminderSource::class]],
]);

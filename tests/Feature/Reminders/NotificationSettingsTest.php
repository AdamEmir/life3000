<?php

use App\Models\User;
use App\Modules\Reminders\Services\ReminderRegistry;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    fakeVapid();
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
});

it('shows the notification settings', function () {
    $device = pushDevice($this->user);
    $defaults = [['service_due', 'event', true, null], ['road_tax', 'event', true, null], ['weigh_in', 'nudge', false, '07:00'], ['meal_log', 'nudge', false, '20:00'], ['water', 'nudge', false, '15:00'], ['weekly_insight', 'event', true, null]];
    $expected = collect(app(ReminderRegistry::class)->all())->values()->map(fn ($source, $i) => [
        'type' => $defaults[$i][0],
        'label' => $source->label(),
        'description' => $source->description(),
        'kind' => $defaults[$i][1],
        'enabled' => $defaults[$i][2],
        'time' => $defaults[$i][3],
    ])->all();
    expect($expected)->toHaveCount(count($defaults));

    $response = $this->actingAs($this->user)->get(route('notifications.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Notifications')
            ->where('push.available', true)
            ->where('push.publicKey', config('webpush.vapid.public_key'))
            ->where('devices.0.id', $device->id)
            ->where('devices.0.label', 'Unknown browser')
            ->where('devices.0.endpointHash', hash('sha256', $device->endpoint))
            ->where('devices.0.addedOn', $device->created_at->setTimezone('Asia/Kuala_Lumpur')->format('Y-m-d'))
            ->where('reminders', $expected)
            ->where('timezone', 'Asia/Kuala_Lumpur'));

    $body = $response->getContent();
    expect($body)->not->toContain($device->endpoint)
        ->not->toContain('/fcm/send/')
        ->not->toContain((string) config('webpush.vapid.private_key'));
});

it('says when push is not set up', function () {
    config(['webpush.vapid.public_key' => '', 'webpush.vapid.private_key' => '']);

    $this->actingAs($this->user)->get(route('notifications.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('push.available', false)->where('push.publicKey', null));
});

it('saves reminder choices', function () {
    $this->actingAs($this->user)->put(route('notifications.update'), ['types' => [
        'service_due' => ['enabled' => 0],
        'road_tax' => ['enabled' => 1],
        'weigh_in' => ['enabled' => 1, 'time' => '07:30'],
        'meal_log' => ['enabled' => 0, 'time' => '20:00'],
        'weekly_insight' => ['enabled' => 0],
    ]])->assertRedirect(route('notifications.edit'));

    $rows = $this->user->reminderPreferences()->get()->keyBy('type');
    expect($rows['service_due']->enabled)->toBeFalse()->and($rows['service_due']->local_time)->toBeNull()
        ->and($rows['weigh_in']->enabled)->toBeTrue()->and($rows['weigh_in']->local_time)->toBe('07:30')
        ->and($rows['meal_log']->enabled)->toBeFalse()->and($rows['meal_log']->local_time)->toBe('20:00')
        ->and($rows['weekly_insight']->enabled)->toBeFalse()->and($rows['weekly_insight']->local_time)->toBeNull();
});

it('refuses a time that is not a quarter hour', function (string $time) {
    $this->actingAs($this->user)->put(route('notifications.update'), ['types' => [
        'service_due' => ['enabled' => 1],
        'road_tax' => ['enabled' => 1],
        'weigh_in' => ['enabled' => 1, 'time' => $time],
        'meal_log' => ['enabled' => 0, 'time' => '20:00'],
        'weekly_insight' => ['enabled' => 1],
    ]])->assertSessionHasErrors('types.weigh_in.time');

    expect($this->user->reminderPreferences()->count())->toBe(0);
})->with(['07:10', '7:30am', '']);

it('allows an empty time when the nudge is off', function () {
    $this->actingAs($this->user)->put(route('notifications.update'), ['types' => [
        'service_due' => ['enabled' => 1],
        'road_tax' => ['enabled' => 1],
        'weigh_in' => ['enabled' => 0, 'time' => ''],
        'meal_log' => ['enabled' => 0, 'time' => '20:00'],
        'weekly_insight' => ['enabled' => 1],
    ]])->assertSessionHasNoErrors();
});

it('ignores unknown types', function () {
    $this->actingAs($this->user)->put(route('notifications.update'), ['types' => [
        'service_due' => ['enabled' => 1],
        'road_tax' => ['enabled' => 1],
        'weigh_in' => ['enabled' => 0, 'time' => '07:00'],
        'meal_log' => ['enabled' => 0, 'time' => '20:00'],
        'weekly_insight' => ['enabled' => 1],
        'foo' => ['enabled' => 1],
    ]])->assertSessionHasNoErrors();

    expect($this->user->reminderPreferences()->where('type', 'foo')->exists())->toBeFalse();
});

it('gives one message for a badly formatted time', function () {
    $response = $this->actingAs($this->user)->putJson(route('notifications.update'), ['types' => [
        'service_due' => ['enabled' => 1],
        'road_tax' => ['enabled' => 1],
        'weigh_in' => ['enabled' => 1, 'time' => '7:30am'],
        'meal_log' => ['enabled' => 0, 'time' => '20:00'],
        'weekly_insight' => ['enabled' => 1],
    ]])->assertUnprocessable();

    expect($response->json('errors.types\\.weigh_in\\.time') ?? $response->json('errors')['types.weigh_in.time'])->toHaveCount(1);
});

it('keeps a type the page did not send, as stored', function (bool $stored) {
    $this->user->reminderPreferences()->create(['type' => 'road_tax', 'enabled' => $stored, 'local_time' => null]);

    $this->actingAs($this->user)->put(route('notifications.update'), ['types' => [
        'service_due' => ['enabled' => 0],
        'weigh_in' => ['enabled' => 1, 'time' => '07:30'],
        'meal_log' => ['enabled' => 0, 'time' => '20:00'],
        'weekly_insight' => ['enabled' => 0],
    ]])->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Reminders saved.']);

    $rows = $this->user->reminderPreferences()->get()->keyBy('type');
    expect($rows['road_tax']->enabled)->toBe($stored)
        ->and($rows['service_due']->enabled)->toBeFalse()
        ->and($rows['weigh_in']->enabled)->toBeTrue()->and($rows['weigh_in']->local_time)->toBe('07:30');
})->with(['enabled stays enabled' => true, 'disabled stays disabled' => false]);

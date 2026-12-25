<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur', 'quiet_from' => '22:00:00', 'quiet_until' => '07:00:00']);
});

it('shows quiet hours in the settings', function () {
    $this->actingAs($this->user)->get(route('notifications.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('quietHours', ['from' => '22:00', 'until' => '07:00'])
            ->where('nudgeWindowMinutes', 120));
});

it('saves quiet hours', function () {
    $this->actingAs($this->user)
        ->put(route('notifications.quiet-hours.update'), ['enabled' => true, 'from' => '23:00', 'until' => '06:30'])
        ->assertRedirect(route('notifications.edit'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Quiet hours saved.']);

    $fresh = $this->user->fresh();
    expect($fresh->quiet_from)->toBe('23:00:00')
        ->and($fresh->quiet_until)->toBe('06:30:00');
});

it('turns quiet hours off', function () {
    $this->actingAs($this->user)
        ->put(route('notifications.quiet-hours.update'), ['enabled' => false, 'from' => '22:00', 'until' => '07:00'])
        ->assertRedirect(route('notifications.edit'));

    $fresh = $this->user->fresh();
    expect($fresh->quiet_from)->toBeNull()->and($fresh->quiet_until)->toBeNull();

    $this->actingAs($fresh)->get(route('notifications.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('quietHours', ['from' => null, 'until' => null]));
});

it('accepts quiet hours of exactly 20 hours', function () {
    $this->actingAs($this->user)
        ->put(route('notifications.quiet-hours.update'), ['enabled' => true, 'from' => '08:00', 'until' => '04:00'])
        ->assertSessionHasNoErrors();

    expect($this->user->fresh()->quiet_from)->toBe('08:00:00')
        ->and($this->user->fresh()->quiet_until)->toBe('04:00:00');
});

it('refuses bad quiet hours', function (array $input, string $field, string $message) {
    $this->actingAs($this->user)
        ->put(route('notifications.quiet-hours.update'), $input)
        ->assertSessionHasErrors([$field => $message]);

    $fresh = $this->user->fresh();
    expect($fresh->quiet_from)->toBe('22:00:00')->and($fresh->quiet_until)->toBe('07:00:00');
})->with([
    'same time' => [['enabled' => true, 'from' => '22:00', 'until' => '22:00'], 'until', 'Pick different start and end times.'],
    'time with seconds' => [['enabled' => true, 'from' => '22:00', 'until' => '22:00:00'], 'until', 'Choose a valid time.'],
    'over 20 hours' => [['enabled' => true, 'from' => '08:00', 'until' => '04:15'], 'until', 'Quiet hours can be at most 20 hours, so reminders still have time to reach you.'],
    'off the quarter hour' => [['enabled' => true, 'from' => '22:10', 'until' => '07:00'], 'from', 'Choose a time on the quarter hour (:00, :15, :30 or :45).'],
    'missing start' => [['enabled' => true, 'until' => '07:00'], 'from', 'Choose a start time.'],
    'bad format' => [['enabled' => true, 'from' => '25:00', 'until' => '07:00'], 'from', 'Choose a valid time.'],
]);

it('only changes the signed-in user\'s quiet hours', function () {
    $other = User::factory()->create(['quiet_from' => '22:00:00', 'quiet_until' => '07:00:00']);

    $this->actingAs($this->user)
        ->put(route('notifications.quiet-hours.update'), ['enabled' => true, 'from' => '23:00', 'until' => '06:00']);

    expect($other->fresh()->quiet_from)->toBe('22:00:00');
});

it('refuses guests', function () {
    $this->put(route('notifications.quiet-hours.update'), ['enabled' => true, 'from' => '23:00', 'until' => '06:00'])
        ->assertRedirect(route('login'));
});

it('gives new users quiet hours from 22:00 to 07:00', function () {
    $user = User::factory()->create();

    expect($user->quiet_from)->toBe('22:00:00')
        ->and($user->quiet_until)->toBe('07:00:00');

    $fresh = $user->fresh();

    expect($fresh->quiet_from)->toBe('22:00:00')
        ->and($fresh->quiet_until)->toBe('07:00:00');
});

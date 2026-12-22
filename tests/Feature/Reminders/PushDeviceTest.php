<?php

use App\Models\User;
use NotificationChannels\WebPush\PushSubscription;

const ANDROID_CHROME = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36';

beforeEach(function () {
    $this->withoutVite();
    fakeVapid();
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
});

function devicePayload(array $overrides = []): array
{
    return array_replace_recursive([
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc',
        'keys' => ['p256dh' => str_repeat('A', 87), 'auth' => str_repeat('b', 22)],
        'content_encoding' => 'aes128gcm',
    ], $overrides);
}

it('turns on a device', function () {
    $this->actingAs($this->user)->from('/settings/notifications')
        ->withHeader('User-Agent', ANDROID_CHROME)
        ->post(route('notifications.devices.store'), devicePayload())
        ->assertRedirect('/settings/notifications');

    $devices = $this->user->pushSubscriptions()->get();
    expect($devices)->toHaveCount(1)->and($devices[0]->device_label)->toBe('Chrome · Android');
});

it('keeps one row when the same device turns on twice', function () {
    $this->actingAs($this->user);
    $this->post(route('notifications.devices.store'), devicePayload())->assertSessionHasNoErrors();
    $this->post(route('notifications.devices.store'), devicePayload())->assertSessionHasNoErrors();

    expect($this->user->pushSubscriptions()->count())->toBe(1);
});

it('moves a device to the account that turned it on last', function () {
    $other = User::factory()->create();
    pushDevice($other, 'https://fcm.googleapis.com/fcm/send/abc');

    $this->actingAs($this->user)->post(route('notifications.devices.store'), devicePayload())->assertSessionHasNoErrors();

    expect($other->pushSubscriptions()->count())->toBe(0)->and($this->user->pushSubscriptions()->count())->toBe(1);
});

it('refuses endpoints outside the push services', function (string $endpoint) {
    $this->actingAs($this->user)->postJson(route('notifications.devices.store'), devicePayload(['endpoint' => $endpoint]))
        ->assertUnprocessable()->assertJsonValidationErrors('endpoint');

    expect(PushSubscription::count())->toBe(0);
})->with([
    'metadata ip' => 'https://169.254.169.254/latest/meta-data',
    'http' => 'http://fcm.googleapis.com/fcm/send/x',
    'suffix host' => 'https://fcm.googleapis.com.evil.test/x',
    'host in path' => 'https://evil.test/fcm.googleapis.com',
    'userinfo' => 'https://u:p@fcm.googleapis.com/x',
    'port' => 'https://fcm.googleapis.com:8443/x',
    'not a url' => 'not a url',
]);

it('accepts the other push services', function (string $endpoint) {
    $this->actingAs($this->user)->postJson(route('notifications.devices.store'), devicePayload(['endpoint' => $endpoint]))
        ->assertRedirect();

    expect($this->user->pushSubscriptions()->count())->toBe(1);
})->with([
    'https://updates.push.services.mozilla.com/wpush/v2/x',
    'https://web.push.apple.com/x',
]);

it('refuses malformed keys', function () {
    $this->actingAs($this->user)->postJson(route('notifications.devices.store'), devicePayload([
        'keys' => ['p256dh' => 'short', 'auth' => str_repeat('+/', 9)],
        'content_encoding' => 'gzip',
    ]))->assertUnprocessable()->assertJsonValidationErrors(['keys.p256dh', 'keys.auth', 'content_encoding']);
});

it('limits devices', function () {
    config(['reminders.max_devices' => 2]);
    pushDevice($this->user, 'https://fcm.googleapis.com/fcm/send/one');
    pushDevice($this->user, 'https://fcm.googleapis.com/fcm/send/two');

    $this->actingAs($this->user)->postJson(route('notifications.devices.store'), devicePayload(['endpoint' => 'https://fcm.googleapis.com/fcm/send/three']))
        ->assertUnprocessable()->assertJsonValidationErrors('endpoint');

    $this->postJson(route('notifications.devices.store'), devicePayload(['endpoint' => 'https://fcm.googleapis.com/fcm/send/two']))
        ->assertRedirect();
    expect($this->user->pushSubscriptions()->count())->toBe(2);
});

it('removes a device', function () {
    $device = pushDevice($this->user);

    $this->actingAs($this->user)->from('/settings/notifications')
        ->delete(route('notifications.devices.destroy', $device->id))
        ->assertRedirect('/settings/notifications');

    expect($this->user->pushSubscriptions()->count())->toBe(0);
});

it('cannot remove another user device', function () {
    $device = pushDevice(User::factory()->create());

    $this->actingAs($this->user)->delete(route('notifications.devices.destroy', $device->id))->assertNotFound();

    expect(PushSubscription::count())->toBe(1);
});

it('is not offered without VAPID keys', function () {
    config(['webpush.vapid.public_key' => '', 'webpush.vapid.private_key' => '']);
    $this->actingAs($this->user);

    $this->post(route('notifications.devices.store'), devicePayload())->assertNotFound();
    $this->post(route('notifications.test'))->assertNotFound();

    expect(PushSubscription::count())->toBe(0);
});

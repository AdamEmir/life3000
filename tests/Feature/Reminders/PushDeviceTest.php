<?php

use App\Models\User;
use App\Modules\Reminders\Rules\PushServiceEndpoint;
use Illuminate\Support\Facades\Validator;
use NotificationChannels\WebPush\PushSubscription;

beforeEach(function () {
    $this->withoutVite();
    fakeVapid();
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    $this->devicePayload = fn (array $overrides = []) => array_replace_recursive([
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc',
        'keys' => ['p256dh' => str_repeat('A', 87), 'auth' => str_repeat('b', 22)],
        'content_encoding' => 'aes128gcm',
    ], $overrides);
});

it('turns on a device', function () {
    $this->actingAs($this->user)->from('/settings/notifications')
        ->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36')
        ->post(route('notifications.devices.store'), ($this->devicePayload)())
        ->assertRedirect('/settings/notifications');

    $devices = $this->user->pushSubscriptions()->get();
    expect($devices)->toHaveCount(1)->and($devices[0]->device_label)->toBe('Chrome · Android');
});

it('keeps one row when the same device turns on twice', function () {
    $this->actingAs($this->user);
    $this->post(route('notifications.devices.store'), ($this->devicePayload)())->assertSessionHasNoErrors();
    $this->post(route('notifications.devices.store'), ($this->devicePayload)())->assertSessionHasNoErrors();

    expect($this->user->pushSubscriptions()->count())->toBe(1);
});

it('moves a device to the account that turned it on last', function () {
    $other = User::factory()->create();
    pushDevice($other, 'https://fcm.googleapis.com/fcm/send/abc');

    $this->actingAs($this->user)->post(route('notifications.devices.store'), ($this->devicePayload)())->assertSessionHasNoErrors();

    expect($other->pushSubscriptions()->count())->toBe(0)->and($this->user->pushSubscriptions()->count())->toBe(1);
});

it('refuses endpoints outside the push services', function (string $endpoint) {
    $this->actingAs($this->user)->postJson(route('notifications.devices.store'), ($this->devicePayload)(['endpoint' => $endpoint]))
        ->assertUnprocessable()->assertJsonValidationErrors('endpoint');

    expect(PushSubscription::count())->toBe(0);
})->with([
    'metadata ip' => 'https://169.254.169.254/latest/meta-data',
    'http' => 'http://fcm.googleapis.com/fcm/send/x',
    'suffix host' => 'https://fcm.googleapis.com.evil.test/x',
    'host in path' => 'https://evil.test/fcm.googleapis.com',
    'userinfo' => 'https://u:p@fcm.googleapis.com/x',
    'port' => 'https://fcm.googleapis.com:8443/x',
    'backslash' => 'https://evil.test\\.push.apple.com/x',
    'backslash windows' => 'https://evil.test\\x.notify.windows.com/x',
    'encoded slash' => 'https://evil.test%2f.push.apple.com/x',
    'null byte' => 'https://evil.test%00.push.apple.com/x',
    'leading dot' => 'https://.push.apple.com/x',
    'empty port' => 'https://fcm.googleapis.com:/x',
    'not a url' => 'not a url',
]);

it('refuses bad endpoints by the rule alone', function (string $endpoint) {
    $validator = Validator::make(['endpoint' => $endpoint], ['endpoint' => [new PushServiceEndpoint]]);

    expect($validator->fails())->toBeTrue();
})->with([
    'https://evil.test\\.push.apple.com/x',
    'https://evil.test\\x.notify.windows.com/x',
    'https://evil.test%2f.push.apple.com/x',
    'https://evil.test%00.push.apple.com/x',
    'https://.push.apple.com/x',
    'https://fcm.googleapis.com:/x',
    'https://fcm.googleapis.com:8443/x',
    'http://fcm.googleapis.com/x',
]);

it('accepts the other push services', function (string $endpoint) {
    $this->actingAs($this->user)->postJson(route('notifications.devices.store'), ($this->devicePayload)(['endpoint' => $endpoint]))
        ->assertRedirect();

    expect($this->user->pushSubscriptions()->count())->toBe(1);
})->with([
    'https://updates.push.services.mozilla.com/wpush/v2/x',
    'https://web.push.apple.com/x',
]);

it('names the endpoint field "device" in errors', function () {
    $this->actingAs($this->user)->postJson(route('notifications.devices.store'), ($this->devicePayload)(['endpoint' => 'https://evil.test/x']))
        ->assertJsonValidationErrors('endpoint');

    expect($this->postJson(route('notifications.devices.store'), [])->json('errors.endpoint.0'))->toBe('The device field is required.');
});

it('refuses malformed keys', function () {
    $this->actingAs($this->user)->postJson(route('notifications.devices.store'), ($this->devicePayload)([
        'keys' => ['p256dh' => 'short', 'auth' => str_repeat('+/', 9)],
        'content_encoding' => 'gzip',
    ]))->assertUnprocessable()->assertJsonValidationErrors(['keys.p256dh', 'keys.auth', 'content_encoding']);
});

it('limits devices', function () {
    config(['reminders.max_devices' => 2]);
    pushDevice($this->user, 'https://fcm.googleapis.com/fcm/send/one');
    pushDevice($this->user, 'https://fcm.googleapis.com/fcm/send/two');

    $this->actingAs($this->user)->postJson(route('notifications.devices.store'), ($this->devicePayload)(['endpoint' => 'https://fcm.googleapis.com/fcm/send/three']))
        ->assertUnprocessable()->assertJsonValidationErrors('endpoint');

    $this->postJson(route('notifications.devices.store'), ($this->devicePayload)(['endpoint' => 'https://fcm.googleapis.com/fcm/send/two']))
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

    $this->post(route('notifications.devices.store'), ($this->devicePayload)())->assertNotFound();
    $this->post(route('notifications.devices.store'), [])->assertNotFound();
    $this->post(route('notifications.test'))->assertNotFound();

    expect(PushSubscription::count())->toBe(0);
});

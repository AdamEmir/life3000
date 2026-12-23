<?php

use App\Models\User;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Notifications\ReminderNotification;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

function deliveryNotification(): ReminderNotification
{
    return new ReminderNotification('service_due', new Reminder(
        'vehicle:5:service:1',
        'due_soon|2027-01-10|-',
        'Service due soon: Engine oil',
        'Myvi: due by Jan 10, 2027',
        '/vehicles/5',
    ), 86400);
}

beforeEach(function () {
    fakeVapid();
    $this->user = User::factory()->create();
});

it('sends an encrypted push to every device', function () {
    $a = pushDevice($this->user);
    $b = pushDevice($this->user);
    Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);

    $this->user->notify(deliveryNotification());

    Http::assertSentCount(2);
    $endpoints = [];
    Http::assertSent(function (Request $request) use (&$endpoints) {
        $endpoints[] = $request->url();

        return $request->method() === 'POST'
            && str_starts_with($request->header('Authorization')[0], 'vapid t=')
            && $request->header('TTL')[0] === '86400'
            && $request->header('Content-Encoding')[0] === 'aes128gcm';
    });
    expect($endpoints)->toEqualCanonicalizing([$a->endpoint, $b->endpoint])
        ->and($this->user->pushSubscriptions()->count())->toBe(2);
});

it('removes a device the push service reports gone', function (int $status) {
    $a = pushDevice($this->user, 'https://fcm.googleapis.com/fcm/send/gone-device');
    $b = pushDevice($this->user, 'https://fcm.googleapis.com/fcm/send/live-device');
    Http::fake([
        $a->endpoint => Http::response('', $status),
        $b->endpoint => Http::response('', 201),
    ]);
    Log::spy(); // the expected "Web push failed" warning must not land in the real log file

    $this->user->notify(deliveryNotification());

    expect($this->user->pushSubscriptions()->pluck('endpoint')->all())->toBe([$b->endpoint]);
})->with([410, 404]);

it('keeps a device after a server error and logs no endpoint', function () {
    $device = pushDevice($this->user);
    Http::fake(['fcm.googleapis.com/*' => Http::response('boom', 500)]);
    Log::spy();

    $this->user->notify(deliveryNotification());

    expect($this->user->pushSubscriptions()->count())->toBe(1);
    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context) use ($device) {
            $json = json_encode($context);

            return $message === 'Web push failed'
                && $context['host'] === 'fcm.googleapis.com'
                && $context['status'] === 500
                && $context['expired'] === false
                && ! str_contains($json, '/fcm/send/')
                && ! str_contains($json, (string) $device->public_key);
        });
});

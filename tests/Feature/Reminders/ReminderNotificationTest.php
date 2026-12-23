<?php

use App\Models\User;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Notifications\ReminderNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use NotificationChannels\WebPush\WebPushChannel;

it('builds a web push message', function () {
    $user = User::factory()->create(['locale' => 'ms']);
    $n = new ReminderNotification('service_due', new Reminder(
        'vehicle:5:service:1',
        'due_soon|2027-01-10|-',
        'Service due soon: Engine oil',
        'Myvi: due by Jan 10, 2027',
        '/vehicles/5',
    ), 86400);

    expect($n->via($user))->toBe([WebPushChannel::class]);

    $msg = $n->toWebPush($user, $n);

    expect($msg->toArray())->toMatchArray([
        'title' => 'Service due soon: Engine oil',
        'body' => 'Myvi: due by Jan 10, 2027',
        'icon' => '/icons/icon-192.png',
        'badge' => '/icons/badge-96.png',
        'tag' => 'service_due:vehicle:5:service:1',
        'renotify' => true,
        'lang' => 'ms',
        'data' => ['url' => '/vehicles/5'],
    ])
        ->and($msg->getOptions())->toBe(['TTL' => 86400, 'urgency' => 'normal'])
        ->and($n)->toBeInstanceOf(ShouldQueue::class)
        ->and($n->tries)->toBe(1)
        ->and($n->timeout)->toBe(60);
});

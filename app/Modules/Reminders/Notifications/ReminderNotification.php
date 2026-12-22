<?php

namespace App\Modules\Reminders\Notifications;

use App\Models\User;
use App\Modules\Reminders\Data\Reminder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * A web push reminder. The text is already translated by whoever built the Reminder.
 */
class ReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    /**
     * @param  string  $type  Reminder type, the first part of the notification tag
     * @param  int  $ttl  Seconds the push service keeps the message
     */
    public function __construct(
        public readonly string $type,
        public readonly Reminder $reminder,
        public readonly int $ttl,
    ) {}

    /**
     * The channels this reminder goes out on: web push only.
     *
     * @return array<int, class-string>
     */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    /**
     * Build the push message for the user's devices.
     */
    public function toWebPush(User $notifiable, mixed $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->reminder->title)
            ->body($this->reminder->body)
            ->icon((string) config('reminders.icon'))
            ->badge((string) config('reminders.badge'))
            ->tag("{$this->type}:{$this->reminder->subject}")
            ->renotify()
            ->lang($notifiable->preferredLocale() ?? config('app.locale'))
            ->data(['url' => $this->reminder->url])
            ->options(['TTL' => $this->ttl, 'urgency' => 'normal']);
    }
}

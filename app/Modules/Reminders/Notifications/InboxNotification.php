<?php

namespace App\Modules\Reminders\Notifications;

use App\Modules\Reminders\Data\Reminder;
use Illuminate\Notifications\Notification;

/**
 * An event reminder stored in the user's in-app list (the bell). Written synchronously, so it joins the
 * dispatcher's transaction.
 */
class InboxNotification extends Notification
{
    /**
     * @param  string  $type  Reminder type, stored as the row's type
     */
    public function __construct(
        public readonly string $type,
        public readonly Reminder $reminder,
    ) {}

    /**
     * The channels: the database only.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * The row's type column: the reminder type.
     */
    public function databaseType(object $notifiable): string
    {
        return $this->type;
    }

    /**
     * The row's data: fixed copy already translated by the source, plus the link.
     *
     * @return array{subject: string, title: string, body: string, url: string}
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'subject' => $this->reminder->subject,
            'title' => $this->reminder->title,
            'body' => $this->reminder->body,
            'url' => $this->reminder->url,
        ];
    }
}

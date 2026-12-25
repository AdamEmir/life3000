<?php

namespace App\Modules\Reminders\Data;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Date;

/**
 * One bell item as shown on the Notifications page, dated in the user's time zone.
 */
final readonly class InboxItemData
{
    /**
     * @param  string  $type  The reminder type
     * @param  string|null  $url  A same-site path, or null when the stored link is missing or leaves the site
     * @param  string  $localDate  Y-m-d in the user's time zone
     * @param  string  $localTime  HH:MM in the user's time zone
     */
    public function __construct(
        public string $id,
        public string $type,
        public string $title,
        public string $body,
        public ?string $url,
        public bool $unread,
        public string $localDate,
        public string $localTime,
        public bool $today,
    ) {}

    /**
     * Build from a notification row, reading the unread flag as it is now (before the page marks it read).
     */
    public static function fromNotification(DatabaseNotification $notification, User $user): self
    {
        $local = Date::parse($notification->created_at)->setTimezone($user->timezone);
        $localDate = $local->format('Y-m-d');
        $url = $notification->data['url'] ?? null;

        return new self(
            (string) $notification->getKey(),
            (string) $notification->type,
            (string) ($notification->data['title'] ?? ''),
            (string) ($notification->data['body'] ?? ''),
            self::isSitePath($url) ? $url : null,
            $notification->unread(),
            $localDate,
            $local->format('H:i'),
            $localDate === $user->today()->format('Y-m-d'),
        );
    }

    /**
     * A same-site path starts with a single slash (not "//host" or "/\host") and has no control or whitespace
     * character anywhere (browsers strip tabs and newlines, so "/\t/host" would become "//host").
     */
    private static function isSitePath(mixed $url): bool
    {
        return is_string($url) && preg_match('#^/(?![/\\\\])#', $url) === 1 && preg_match('/[\x00-\x20]/', $url) !== 1;
    }
}

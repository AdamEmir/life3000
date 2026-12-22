<?php

namespace App\Modules\Reminders\Data;

use InvalidArgumentException;

/**
 * One reminder to show: what it is about, which due state it is in, the translated text and where it links.
 */
final readonly class Reminder
{
    /**
     * @param  string  $subject  Stable id of the thing (1-100 chars), also the notification tag
     * @param  string  $dueKey  Which due state this is (max 100 chars); a change means a new reminder
     * @param  string  $url  Same-origin path only, e.g. /vehicles/5
     *
     * @throws InvalidArgumentException when a key is empty or too long or the url leaves the site
     */
    public function __construct(
        public string $subject,
        public string $dueKey,
        public string $title,
        public string $body,
        public string $url,
    ) {
        if ($subject === '' || strlen($subject) > 100) {
            throw new InvalidArgumentException('The reminder subject must be 1 to 100 characters.');
        }

        if (strlen($dueKey) > 100) {
            throw new InvalidArgumentException('The reminder due key must be at most 100 characters.');
        }

        if (! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            throw new InvalidArgumentException('The reminder url must be a same-origin path.');
        }
    }
}

<?php

namespace App\Support;

use DateTimeZone;
use IntlTimeZone;

/**
 * Normalises a time zone name from a browser to the current IANA name the server knows.
 *
 * Browsers still report legacy names (Chrome: "Asia/Calcutta", "Europe/Kiev"). Ubuntu moved those aliases into the
 * optional tzdata-legacy package, so PHP on such a server rejects them, while macOS keeps them. ICU (the intl
 * extension) carries its own mapping, so the result is the same on every server. Found by CI, Adam 2026-12-21.
 */
final class TimeZoneName
{
    /**
     * Return the current IANA name for $name, or null when it is not a time zone at all.
     *
     * @param  string  $name  A zone name as sent by a browser, current or legacy.
     * @return string|null The current IANA name (e.g. "Asia/Kolkata"), or null when unknown.
     */
    public static function canonical(string $name): ?string
    {
        if ($name === '') {
            return null;
        }

        $current = DateTimeZone::listIdentifiers();

        if (in_array($name, $current, true)) {
            return $name;
        }

        $iana = IntlTimeZone::getIanaID($name);

        if (is_string($iana) && in_array($iana, $current, true)) {
            return $iana;
        }

        // A legacy alias that this server's own zone database still has (macOS, or Ubuntu with tzdata-legacy).
        return in_array($name, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true) ? $name : null;
    }
}

<?php

namespace App\Modules\Reminders\Services;

/**
 * Turns a User-Agent header into a short device name such as "Chrome · Android".
 */
class DeviceLabel
{
    /** Browser tokens, first match wins (Edge and Chrome UAs also contain "Chrome/" and "Safari/"). */
    private const BROWSERS = [
        'SamsungBrowser' => 'Samsung Internet',
        'Edg/' => 'Edge',
        'EdgA/' => 'Edge',
        'EdgiOS/' => 'Edge',
        'CriOS/' => 'Chrome',
        'Chrome/' => 'Chrome',
        'FxiOS/' => 'Firefox',
        'Firefox/' => 'Firefox',
        'Safari/' => 'Safari',
    ];

    /** Platform tokens, first match wins (Android UAs also contain "Linux"; iOS UAs contain "Mac OS X"). */
    private const PLATFORMS = [
        'iPhone' => 'iPhone',
        'iPad' => 'iPad',
        'Android' => 'Android',
        'Windows' => 'Windows',
        'Macintosh' => 'macOS',
        'Linux' => 'Linux',
    ];

    /**
     * "{browser} · {platform}", or null when either part is not recognised.
     */
    public static function fromUserAgent(?string $userAgent): ?string
    {
        if ($userAgent === null || $userAgent === '') {
            return null;
        }

        $browser = self::firstMatch(self::BROWSERS, $userAgent);
        $platform = self::firstMatch(self::PLATFORMS, $userAgent);

        return $browser !== null && $platform !== null ? "{$browser} · {$platform}" : null;
    }

    /**
     * @param  array<string, string>  $map  Token => name
     */
    private static function firstMatch(array $map, string $userAgent): ?string
    {
        foreach ($map as $token => $name) {
            if (str_contains($userAgent, $token)) {
                return $name;
            }
        }

        return null;
    }
}

<?php

namespace App\Modules\Reminders\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Accepts only https endpoints on a known push service host (no port, no credentials), so the server cannot be made
 * to POST to arbitrary addresses.
 */
class PushServiceEndpoint implements ValidationRule
{
    /**
     * Fail unless the endpoint is https, on a host in config('reminders.push_hosts'), without port or userinfo.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $parts = is_string($value) && ! str_contains($value, '\\') ? parse_url($value) : false;
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';

        $valid = is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && ! isset($parts['port']) && ! isset($parts['user']) && ! isset($parts['pass'])
            && stripos((string) $value, '//'.$host.':') === false
            && preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $host) === 1
            && Str::is((array) config('reminders.push_hosts'), $host);

        if (! $valid) {
            $fail(__("This isn't a supported push service."));
        }
    }
}

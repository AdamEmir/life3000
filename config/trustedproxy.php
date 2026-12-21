<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Behind a reverse proxy or load balancer the request reaches PHP over plain
    | http, so $request->secure() is false unless the proxy is trusted and its
    | X-Forwarded-Proto header is honoured. Inertia's history encryption depends
    | on it. Set TRUSTED_PROXIES to "*" (trust the calling proxy) or a comma
    | separated list of IPs/CIDRs. Unset means no proxy is trusted. Illuminate's
    | TrustProxies middleware reads this key, and reading it from config keeps it
    | working after `php artisan config:cache`.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];

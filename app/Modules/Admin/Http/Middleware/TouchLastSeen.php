<?php

namespace App\Modules\Admin\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records when the signed-in user was last active, at most once every 5 minutes, without touching updated_at.
 */
class TouchLastSeen
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ($user->last_seen_at === null || $user->last_seen_at->lt(now()->subMinutes(5)))) {
            $user->last_seen_at = now();
            $user->withoutTimestamps(fn () => $user->saveQuietly());
        }

        return $next($request);
    }
}

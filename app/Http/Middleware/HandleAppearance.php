<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shares the appearance cookie (light, dark or system; default system) with the Blade root view,
 * so the first server-rendered paint uses the right theme.
 */
class HandleAppearance
{
    /**
     * Share the appearance cookie with views as $appearance, defaulting to system.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        View::share('appearance', $request->cookie('appearance') ?? 'system');

        return $next($request);
    }
}

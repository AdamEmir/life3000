<?php

namespace App\Http\Middleware;

use App\Enums\Locale;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the app locale for the request from the user's saved language or the guest's locale cookie.
 */
class SetLocale
{
    /**
     * Use the signed-in user's language, else the locale cookie (guests), else the app default.
     *
     * Only known Locale values are accepted, so a tampered cookie cannot pick an arbitrary lang file.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $cookie = $request->cookie('locale');
        $candidate = $user instanceof User ? $user->locale : (is_string($cookie) ? $cookie : null);

        App::setLocale(($candidate === null ? null : Locale::tryFrom($candidate)?->value) ?? config('app.locale'));

        return $next($request);
    }
}

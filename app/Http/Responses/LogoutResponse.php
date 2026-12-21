<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fortify's logout response, plus a browser-history wipe.
 *
 * Why: on a shared phone, Back after logout would otherwise restore the previous
 * user's pages from Inertia's history state. The flag lives in the fresh
 * post-logout session and is consumed by the next Inertia page response.
 */
class LogoutResponse implements LogoutResponseContract
{
    /**
     * Redirect after logout (204 for JSON) and ask the client to clear its history.
     *
     * @param  Request  $request
     * @return Response
     */
    public function toResponse($request)
    {
        Inertia::clearHistory();

        return $request->wantsJson()
            ? new JsonResponse('', 204)
            : redirect(Fortify::redirects('logout', '/'));
    }
}

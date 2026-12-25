<?php

namespace App\Http\Middleware;

use App\Data\AuthUser;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inertia's request middleware: sets the root view, encrypts history on secure requests and shares the
 * app name, locale, signed-in user and sidebar state with every page.
 */
class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Encrypt Inertia's browser history on secure requests only.
     *
     * Why: encrypted history makes the previous user's pages unreadable after a
     * logout on a shared phone. It needs crypto.subtle (a secure context), so
     * plain-http local development stays unencrypted.
     *
     * @param  \Closure(Request): Response  $next
     */
    public function handle(Request $request, \Closure $next): Response
    {
        Inertia::encryptHistory($request->secure());

        return parent::handle($request, $next);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => app()->getLocale(),
            'auth' => [
                'user' => $request->user() instanceof User ? AuthUser::fromUser($request->user()) : null,
            ],
            // A closure, so it is read after the controller has marked the items read.
            'inbox' => fn () => $request->user() instanceof User ? ['unread' => $request->user()->unreadNotifications()->count()] : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}

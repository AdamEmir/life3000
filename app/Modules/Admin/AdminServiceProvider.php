<?php

namespace App\Modules\Admin;

use App\Models\User;
use App\Modules\Admin\Console\AdminGrantCommand;
use App\Modules\Admin\Console\AdminRevokeCommand;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;

/**
 * Wires the owner-only admin area: the admin gate and the admin:grant / admin:revoke commands.
 */
class AdminServiceProvider extends ServiceProvider
{
    /**
     * Define the admin gate and register the commands.
     */
    public function boot(): void
    {
        Gate::define('admin', fn (User $user): bool => $user->isActiveAdmin());

        // The one place every login passes through (password, two-factor challenge, passkey): refuse a disabled
        // account right away. A remember-me restore is left to the BlockDisabledUser middleware.
        Event::listen(function (Login $event): void {
            $guard = Auth::guard($event->guard);

            if (! $event->user instanceof User || $event->user->disabled_at === null || ! $guard instanceof SessionGuard || $guard->viaRemember()) {
                return;
            }

            $guard->logout();
            request()->session()->invalidate();
            request()->session()->regenerateToken();

            throw ValidationException::withMessages([Fortify::username() => __('This account is disabled.')]);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([AdminGrantCommand::class, AdminRevokeCommand::class]);
        }
    }
}

<?php

namespace App\Modules\Admin;

use App\Models\User;
use App\Modules\Admin\Console\AdminGrantCommand;
use App\Modules\Admin\Console\AdminRevokeCommand;
use App\Modules\Admin\Settings\AiSettings;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\SessionGuard;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;

/**
 * Wires the owner-only admin area: the admin gate, the AI settings laid over .env, and the admin:grant /
 * admin:revoke commands.
 */
class AdminServiceProvider extends ServiceProvider
{
    /**
     * Bind AiSettings as a singleton, so it keeps the .env values it found first for the life of the process.
     */
    public function register(): void
    {
        $this->app->singleton(AiSettings::class);
    }

    /**
     * Define the admin gate, apply the saved AI settings (now and before each queued job) and register the commands.
     */
    public function boot(): void
    {
        $this->applyAiSettings();

        // A worker lives for many jobs: pick up a setting saved in the meantime (one cache read when none changed).
        Queue::before(fn () => app(AiSettings::class)->apply());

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

    /**
     * Lay the saved AI settings over .env. AiSettings skips a missing app_settings table (a fresh install, a migrate
     * run); without a database at all (package discovery, a first deploy) .env alone applies.
     *
     * Never while caching the config: config:cache boots a fresh app and writes its config to disk, so the overrides
     * would become the .env values a cleared setting falls back to.
     */
    private function applyAiSettings(): void
    {
        if ($this->cachingConfig()) {
            return;
        }

        try {
            $this->app->make(AiSettings::class)->apply();
        } catch (QueryException) {
            // No database to read the settings from yet: config keeps its .env values.
        }
    }

    /**
     * Whether this run is config:cache or optimize. Every argument is scanned (options skipped), so
     * `artisan --env=production config:cache` is caught too.
     */
    private function cachingConfig(): bool
    {
        if (! $this->app->runningInConsole()) {
            return false;
        }

        foreach (array_slice((array) ($_SERVER['argv'] ?? []), 1) as $arg) {
            if (is_string($arg) && ! str_starts_with($arg, '-') && in_array($arg, ['config:cache', 'optimize'], true)) {
                return true;
            }
        }

        return false;
    }
}

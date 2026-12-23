<?php

namespace App\Modules\Admin;

use App\Models\User;
use App\Modules\Admin\Console\AdminGrantCommand;
use App\Modules\Admin\Console\AdminRevokeCommand;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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

        if ($this->app->runningInConsole()) {
            $this->commands([AdminGrantCommand::class, AdminRevokeCommand::class]);
        }
    }
}

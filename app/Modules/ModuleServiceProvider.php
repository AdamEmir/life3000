<?php

namespace App\Modules;

use Illuminate\Support\ServiceProvider;

/**
 * Loads every module under app/Modules/* (currently its routes.php).
 *
 * A module is a folder with its own Models, Http, Data, Enums, Services and a
 * routes.php; adding one needs no registration beyond creating the folder. Each
 * routes.php declares its own middleware group (e.g. web, auth, verified).
 */
class ModuleServiceProvider extends ServiceProvider
{
    /**
     * Load each module's routes.php with loadRoutesFrom(), which skips the files when the route cache exists.
     *
     * Middleware is not applied here: a module's routes.php wraps its routes in the groups it needs.
     */
    public function boot(): void
    {
        foreach (glob(__DIR__.'/*/routes.php') ?: [] as $routes) {
            $this->loadRoutesFrom($routes);
        }
    }
}

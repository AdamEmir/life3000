<?php

namespace App\Modules;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Loads every module under app/Modules/* (currently its routes.php).
 *
 * A module is a folder with its own Models, Http, Data, Enums, Services and a
 * routes.php; adding one needs no registration beyond creating the folder.
 */
class ModuleServiceProvider extends ServiceProvider
{
    /**
     * Load each module's routes behind the web, auth and verified middleware.
     */
    public function boot(): void
    {
        foreach (glob(__DIR__.'/*/routes.php') ?: [] as $routes) {
            Route::middleware(['web', 'auth', 'verified'])->group($routes);
        }
    }
}

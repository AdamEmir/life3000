<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

/**
 * App-wide defaults: immutable dates, no destructive DB commands in production and stricter
 * password rules in production.
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Nothing to register: module services are bound in their own providers.
     */
    public function register(): void
    {
        //
    }

    /**
     * Apply the app-wide defaults.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Use CarbonImmutable for dates, block destructive DB commands in production and require strong
     * passwords (12+ characters, mixed case, numbers, symbols, not breached) in production only.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}

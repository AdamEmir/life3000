<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        // Inertia's SSR gateway would POST to the Vite dev server on every page render; tests render client-side.
        config(['inertia.ssr.enabled' => false]);
    }

    /**
     * Abort before RefreshDatabase can wipe a real database.
     *
     * Runs ahead of the trait hooks (which migrate:fresh). Why: without
     * .env.testing the app would point tests at the dev database.
     */
    protected function setUpTraits()
    {
        $database = config('database.connections.'.config('database.default').'.database');

        if (! static::isSafeTestDatabase(is_string($database) ? $database : null)) {
            throw new \RuntimeException(sprintf(
                'Refusing to run tests against database [%s]: its name must end in "_test". Create .env.testing so tests use a dedicated test database.',
                (string) $database,
            ));
        }

        return parent::setUpTraits();
    }

    /**
     * Whether a configured database name is safe to wipe: a name ending in "_test" or an in-memory SQLite.
     */
    public static function isSafeTestDatabase(?string $name): bool
    {
        return $name === ':memory:' || ($name !== null && str_ends_with($name, '_test'));
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}

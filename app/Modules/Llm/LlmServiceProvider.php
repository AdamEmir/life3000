<?php

namespace App\Modules\Llm;

use App\Models\User;
use App\Modules\Llm\Clients\FakeLlmClient;
use App\Modules\Llm\Clients\LlmClient;
use App\Modules\Llm\Clients\OpenAiCompatibleClient;
use App\Modules\Llm\Console\LlmSmokeCommand;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Exceptions\LlmException;
use App\Modules\Llm\Services\PhotoStore;
use Illuminate\Support\ServiceProvider;

/**
 * Binds the LlmClient for the configured driver and removes a deleted account's photos.
 */
class LlmServiceProvider extends ServiceProvider
{
    /**
     * Bind LlmClient as a singleton: openai, fake, or (no driver) a client that throws Unavailable.
     */
    public function register(): void
    {
        $this->app->singleton(LlmClient::class, fn (): LlmClient => match (config('llm.driver')) {
            'openai' => new OpenAiCompatibleClient(
                (string) config('llm.base_url'),
                config('llm.username'),
                config('llm.password'),
                (int) config('llm.timeout_ms'),
            ),
            'fake' => new FakeLlmClient,
            default => throw LlmException::of(LlmFailure::Unavailable),
        });
    }

    /**
     * Delete every photo of a deleted account (its drafts go with the users row through the foreign key), and
     * register the smoke command when running in console.
     */
    public function boot(): void
    {
        User::deleted(fn (User $user) => $this->app->make(PhotoStore::class)->deleteAllFor($user->id));

        if ($this->app->runningInConsole()) {
            $this->commands([LlmSmokeCommand::class]);
        }
    }
}

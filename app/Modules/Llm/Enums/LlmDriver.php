<?php

namespace App\Modules\Llm\Enums;

/**
 * Which LLM client the app talks to.
 */
enum LlmDriver: string
{
    case OpenAi = 'openai';
    case Fake = 'fake';

    /**
     * Choose the driver from the explicit LLM_DRIVER, the provider base URL and the app environment.
     *
     * The fake driver exists only in local / testing; elsewhere no provider means no driver (AI hidden).
     */
    public static function resolve(string $explicit, string $baseUrl, string $appEnv): ?self
    {
        $fake = in_array($appEnv, ['local', 'testing'], true) ? self::Fake : null;

        return match (true) {
            $explicit === 'fake' => $fake,
            $explicit === 'openai' => $baseUrl !== '' ? self::OpenAi : null,
            $baseUrl !== '' => self::OpenAi,
            default => $fake,
        };
    }
}

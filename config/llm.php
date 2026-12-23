<?php

use App\Modules\Llm\Enums\LlmDriver;

/*
| An empty .env value is '' (not null), so every key is read with `env(...) ?: default`.
*/

$defaultModel = env('OLLAMA_MODEL') ?: 'Muse-Glimmer-1.5';

return [
    'driver' => LlmDriver::resolve(
        (string) env('LLM_DRIVER'),
        (string) env('OLLAMA_BASE_URL'),
        (string) env('APP_ENV', 'production'),
    )?->value,

    'base_url' => env('OLLAMA_BASE_URL') ?: null,
    'username' => env('OLLAMA_USERNAME') ?: null,
    'password' => env('OLLAMA_PASSWORD') ?: null,
    // Never above 150 s: the AI jobs time out at 170 s, so a longer client timeout would be cut short by the job.
    'timeout_ms' => min((int) (env('OLLAMA_TIMEOUT_MS') ?: 120000), 150000),

    // Reasoning tokens count against this; below ~4000 the answer can come back empty, so it never goes lower.
    'max_tokens' => max(4000, (int) (env('LLM_MAX_TOKENS') ?: 6000)),
    'temperature' => 0.2,

    // How hard the model thinks before it answers: low, medium, high or xhigh (fewer thinking tokens is a faster
    // answer). Empty or anything else leaves it to the model's own default. The model refuses "none": thinking stays on.
    'reasoning_effort' => env('LLM_REASONING_EFFORT') ?: null,

    // refine_meal (Fix with AI) has no keys of its own: it uses the meal_text model and limit.
    'models' => [
        'meal_text' => env('LLM_MODEL_MEAL_TEXT') ?: $defaultModel,
        'meal_photo' => env('LLM_MODEL_MEAL_PHOTO') ?: $defaultModel,
        'service_receipt' => env('LLM_MODEL_SERVICE_RECEIPT') ?: $defaultModel,
        'weekly_insight' => env('LLM_MODEL_INSIGHTS') ?: $defaultModel,
        'chat' => env('LLM_MODEL_CHAT') ?: $defaultModel,
    ],

    // Calls per user per limit window (limit_windows, else a rolling hour).
    'limits' => [
        'meal_text' => 30,
        'meal_photo' => 20,
        'service_receipt' => 10,
        'weekly_insight' => 3,
        'chat' => 30,
    ],

    // Seconds a limit counts calls over, for tasks whose window is not one hour.
    'limit_windows' => [
        'weekly_insight' => 86400,
    ],

    'draft_stale_after_s' => 210,
    'draft_ttl_hours' => 24,

    'photo_disk' => env('LLM_PHOTO_DISK') ?: 'local',

    'fake_delay_ms' => (int) (env('LLM_FAKE_DELAY_MS') ?: 0),
];

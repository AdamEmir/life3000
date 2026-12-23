<?php

namespace App\Modules\Admin\Settings;

use App\Models\User;
use App\Modules\Admin\Data\AiSettingData;
use App\Modules\Admin\Models\AppSetting;
use App\Modules\Llm\Clients\LlmClient;
use App\Modules\Llm\Data\LlmOptions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The AI settings an admin may change, stored in app_settings and laid over the .env values in config('llm.*').
 *
 * Resolve it from the container (a singleton): it keeps the .env values it found on its first use, so a cleared
 * override restores them even in a long-running queue worker. The AI connection (base URL, username, password) is
 * never one of the keys.
 */
final class AiSettings
{
    /** Where the stored overrides are cached (key => value), forgotten on every save and clear. */
    public const string CACHE_KEY = 'admin:app_settings';

    /** @var list<string> */
    private const array MODEL_RULES = ['required', 'string', 'min:1', 'max:100'];

    /** @var list<string> */
    private const array LIMIT_RULES = ['required', 'integer', 'min:0', 'max:1000'];

    /**
     * Every setting: the config path it overrides and the rules a value must pass. The value type follows the rules
     * (boolean, integer, numeric, else string); a nullable key may also be null.
     *
     * enabled is a switch over llm.driver: false sets the driver to null, true keeps the .env driver (none stays none).
     * The reasoning_effort "in" rule lists LlmOptions::REASONING_EFFORTS.
     *
     * @var array<string, array{config: string, rules: list<string>}>
     */
    public const array KEYS = [
        'enabled' => ['config' => 'llm.driver', 'rules' => ['required', 'boolean']],
        'reasoning_effort' => ['config' => 'llm.reasoning_effort', 'rules' => ['nullable', 'string', 'in:low,medium,high,xhigh']],
        'models.meal_text' => ['config' => 'llm.models.meal_text', 'rules' => self::MODEL_RULES],
        'models.meal_photo' => ['config' => 'llm.models.meal_photo', 'rules' => self::MODEL_RULES],
        'models.service_receipt' => ['config' => 'llm.models.service_receipt', 'rules' => self::MODEL_RULES],
        'models.weekly_insight' => ['config' => 'llm.models.weekly_insight', 'rules' => self::MODEL_RULES],
        'models.chat' => ['config' => 'llm.models.chat', 'rules' => self::MODEL_RULES],
        'limits.meal_text' => ['config' => 'llm.limits.meal_text', 'rules' => self::LIMIT_RULES],
        'limits.meal_photo' => ['config' => 'llm.limits.meal_photo', 'rules' => self::LIMIT_RULES],
        'limits.service_receipt' => ['config' => 'llm.limits.service_receipt', 'rules' => self::LIMIT_RULES],
        'limits.weekly_insight' => ['config' => 'llm.limits.weekly_insight', 'rules' => self::LIMIT_RULES],
        'limits.chat' => ['config' => 'llm.limits.chat', 'rules' => self::LIMIT_RULES],
        'timeout_ms' => ['config' => 'llm.timeout_ms', 'rules' => ['required', 'integer', 'min:10000', 'max:150000']],
        'max_tokens' => ['config' => 'llm.max_tokens', 'rules' => ['required', 'integer', 'min:4000', 'max:32000']],
        'temperature' => ['config' => 'llm.temperature', 'rules' => ['required', 'numeric', 'min:0', 'max:1']],
    ];

    /**
     * The config values of every key as they were before the first apply (the .env values), by key.
     *
     * @var array<string, mixed>|null
     */
    private ?array $env = null;

    /**
     * The overrides now written into config, by key in KEYS order.
     *
     * @var array<string, bool|int|float|string|null>
     */
    private array $applied = [];

    /**
     * Write the stored overrides into config on top of the .env values, and drop the resolved LlmClient so the next
     * one is built from the new config.
     *
     * Idempotent and cheap: one cache read, and nothing is written when the overrides are the ones already applied.
     * A key without an override gets its .env value back.
     */
    public function apply(): void
    {
        $env = $this->env();
        $stored = $this->stored();

        if ($stored === $this->applied) {
            return;
        }

        $values = [];
        foreach (self::KEYS as $key => $setting) {
            $values[$setting['config']] = array_key_exists($key, $stored)
                ? $this->configValue($key, $stored[$key])
                : $env[$key];
        }

        config($values);
        $this->applied = $stored;

        app()->forgetInstance(LlmClient::class);
    }

    /**
     * Save an override and apply it. The log names the key and the admin, never the value.
     *
     * @throws ValidationException When the key is unknown, the value fails its rules, or enabled is turned on while
     *                             .env has no driver (it would be saved yet change nothing)
     */
    public function set(string $key, mixed $value, User $by): void
    {
        $value = $this->validated($key, $value);

        if ($key === 'enabled' && $value === true && $this->env()['enabled'] === null) {
            throw ValidationException::withMessages(['value' => __('No AI driver is set in .env.')]);
        }

        AppSetting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $by->id]);

        $this->changed($key, $by);
    }

    /**
     * Remove an override, so the .env value applies again.
     *
     * @throws ValidationException When the key is unknown
     */
    public function clear(string $key, User $by): void
    {
        $this->validated($key, null, checkValue: false);

        AppSetting::query()->whereKey($key)->delete();

        $this->changed($key, $by);
    }

    /**
     * Whether .env names an AI driver, whatever an admin switched on or off since.
     */
    public function envDriverSet(): bool
    {
        return $this->env()['enabled'] !== null;
    }

    /**
     * Every setting with the value in effect, its source and the .env value under it.
     *
     * @return list<AiSettingData>
     */
    public function all(): array
    {
        $env = $this->env();
        $stored = $this->stored();

        $settings = [];
        foreach (array_keys(self::KEYS) as $key) {
            $here = array_key_exists($key, $stored);

            $settings[] = new AiSettingData(
                $key,
                $this->shown($key, $here ? $this->configValue($key, $stored[$key]) : $env[$key]),
                $here ? 'here' : 'env',
                $this->shown($key, $env[$key]),
            );
        }

        return $settings;
    }

    /**
     * The .env values of every key, read from config on first use (before any override is written).
     *
     * @return array<string, mixed>
     */
    private function env(): array
    {
        if ($this->env === null) {
            $this->env = [];
            foreach (self::KEYS as $key => $setting) {
                $this->env[$key] = config($setting['config']);
            }
        }

        return $this->env;
    }

    /**
     * The stored overrides, typed, by key in KEYS order; none while the table does not exist yet (a fresh install,
     * a migrate run). Read from the cache, so a request costs one cache read.
     *
     * @return array<string, bool|int|float|string|null>
     */
    private function stored(): array
    {
        $rows = Cache::get(self::CACHE_KEY);

        if (! is_array($rows)) {
            if (! Schema::hasTable('app_settings')) {
                return [];
            }

            $rows = Cache::rememberForever(
                self::CACHE_KEY,
                fn (): array => AppSetting::query()->pluck('value', 'key')->all(),
            );
        }

        $stored = [];
        foreach (array_keys(self::KEYS) as $key) {
            if (array_key_exists($key, $rows)) {
                $stored[$key] = self::cast($key, $rows[$key]);
            }
        }

        return $stored;
    }

    /**
     * Forget the cache, apply the overrides and log who changed which key.
     */
    private function changed(string $key, User $by): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->apply();

        Log::info('AI setting changed', ['key' => $key, 'by' => $by->id]);
    }

    /**
     * Check the key (and the value against its rules) and return the value typed.
     *
     * @throws ValidationException
     */
    private function validated(string $key, mixed $value, bool $checkValue = true): bool|int|float|string|null
    {
        $rules = ['key' => ['required', Rule::in(array_keys(self::KEYS))]];

        if ($checkValue && array_key_exists($key, self::KEYS)) {
            $rules['value'] = self::KEYS[$key]['rules'];
        }

        Validator::make(['key' => $key, 'value' => $value], $rules)->validate();

        return $checkValue ? self::cast($key, $value) : null;
    }

    /**
     * The config value an override stands for: enabled false is no driver, true the .env driver.
     */
    private function configValue(string $key, bool|int|float|string|null $value): mixed
    {
        if ($key === 'enabled') {
            return $value ? $this->env()['enabled'] : null;
        }

        return $value;
    }

    /**
     * A config value as the admin page shows it: enabled as whether a driver is set, the thinking level as the one
     * sent (null when unset or not accepted), anything else typed.
     */
    private function shown(string $key, mixed $value): bool|int|float|string|null
    {
        return match ($key) {
            'enabled' => $value !== null,
            'reasoning_effort' => LlmOptions::reasoningEffort($value),
            default => self::cast($key, $value),
        };
    }

    /**
     * A value in the type its rules name: boolean, integer, numeric (float), else string; null stays null.
     */
    private static function cast(string $key, mixed $value): bool|int|float|string|null
    {
        $rules = self::KEYS[$key]['rules'];

        return match (true) {
            $value === null => null,
            in_array('boolean', $rules, true) => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            in_array('integer', $rules, true) => is_numeric($value) ? (int) $value : 0,
            in_array('numeric', $rules, true) => is_numeric($value) ? (float) $value : 0.0,
            default => is_scalar($value) ? (string) $value : '',
        };
    }
}

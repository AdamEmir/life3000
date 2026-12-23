<?php

namespace App\Modules\Admin\Data;

/**
 * One AI setting as the admin page shows it: the value in effect, where it comes from and the .env value under it.
 */
final readonly class AiSettingData
{
    /**
     * @param  string  $key  An AiSettings::KEYS key
     * @param  bool|int|float|string|null  $value  The value in effect
     * @param  'here'|'env'  $source  here: saved in the admin area; env: the .env value
     * @param  bool|int|float|string|null  $envValue  The .env value, which a clear restores
     */
    public function __construct(
        public string $key,
        public bool|int|float|string|null $value,
        public string $source,
        public bool|int|float|string|null $envValue,
    ) {}
}

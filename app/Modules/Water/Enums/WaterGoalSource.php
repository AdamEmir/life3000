<?php

namespace App\Modules\Water\Enums;

/**
 * Where a daily water goal comes from.
 */
enum WaterGoalSource: string
{
    /** 35 ml per kg of the latest weight. */
    case Weight = 'weight';

    /** The user typed their own goal. */
    case Custom = 'custom';

    /** 2 litres, because there is no weight yet. */
    case Default = 'default';
}

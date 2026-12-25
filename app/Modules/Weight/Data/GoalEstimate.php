<?php

namespace App\Modules\Weight\Data;

use App\Modules\Weight\Enums\GoalStatus;

/**
 * The goal date estimate, as sent to the Vue pages.
 */
final readonly class GoalEstimate
{
    /**
     * @param  float|null  $goalKg  The goal weight; null without a goal
     * @param  string|null  $date  Y-m-d, only when on track
     * @param  float|null  $weeklyKg  Fitted change per week, 2 decimals; null for no goal, not enough data and reached
     * @param  bool  $tooFast  The pace is more than 1% of body weight per week
     */
    public function __construct(
        public GoalStatus $status,
        public ?float $goalKg = null,
        public ?string $date = null,
        public ?float $weeklyKg = null,
        public bool $tooFast = false,
    ) {}
}

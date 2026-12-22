<?php

namespace App\Modules\Insights\Data;

use App\Modules\Profile\Data\DailyTargets;
use App\Modules\Profile\Enums\Goal;
use JsonSerializable;

/**
 * The user's daily targets and goal, as the model sees them in a summary.
 */
final readonly class SummaryTargets implements JsonSerializable
{
    /**
     * @param  int  $kcal  Daily calorie target
     * @param  int  $proteinG  Daily protein target in grams
     * @param  int  $carbsG  Daily carbohydrate target in grams
     * @param  int  $fatG  Daily fat target in grams
     * @param  Goal  $goal  Lose, maintain or gain (sent as its value)
     */
    public function __construct(
        public int $kcal,
        public int $proteinG,
        public int $carbsG,
        public int $fatG,
        public Goal $goal,
    ) {}

    /**
     * Build from the profile's calculated targets and its goal.
     */
    public static function fromTargets(DailyTargets $targets, Goal $goal): self
    {
        return new self($targets->kcal, $targets->proteinG, $targets->carbsG, $targets->fatG, $goal);
    }

    /**
     * The prompt shape: snake_case keys.
     *
     * @return array{kcal: int, protein_g: int, carbs_g: int, fat_g: int, goal: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'kcal' => $this->kcal,
            'protein_g' => $this->proteinG,
            'carbs_g' => $this->carbsG,
            'fat_g' => $this->fatG,
            'goal' => $this->goal->value,
        ];
    }
}

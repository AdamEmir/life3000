/** Where a daily water goal comes from (App\Modules\Water\Enums\WaterGoalSource). */
export type WaterGoalSource = 'weight' | 'custom' | 'default';

/** As serialised by App\Modules\Water\Data\WaterGoalData. */
export type WaterGoal = {
    ml: number;
    glasses: number;
    source: WaterGoalSource;
};

/** As serialised by App\Modules\Water\Data\WaterDay. */
export type WaterDay = {
    /** Y-m-d */
    date: string;
    glasses: number;
    ml: number;
    goal: WaterGoal;
};

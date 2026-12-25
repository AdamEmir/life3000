import type { FoodReasoning } from '@/types/llm';

/** Which meal of the day (App\Modules\Nutrition\Enums\MealType). */
export type MealType = 'breakfast' | 'lunch' | 'dinner' | 'snack';

/** Where a meal came from (App\Modules\Nutrition\Enums\MealSource): typed in, or an AI estimate of text or a photo. */
export type MealSource = 'manual' | 'text_ai' | 'photo_ai';

/** As serialised by App\Modules\Nutrition\Data\NutritionTotals. Grams have 1 decimal. */
export type NutritionTotals = {
    /** Negative in a remainder when over the target. */
    kcal: number;
    proteinG: number;
    carbsG: number;
    fatG: number;
    /** Sugar, added sugar and fibre in grams and sodium in mg; null when no food of the day knows it. */
    sugarG: number | null;
    addedSugarG: number | null;
    fibreG: number | null;
    sodiumMg: number | null;
    /** Foods added up, and how many of them know at least one of the four extras above. */
    foodCount: number;
    extrasKnown: number;
};

/** As serialised by App\Modules\Nutrition\Data\NutrientLimitsData. */
export type NutrientLimits = {
    addedSugarMaxG: number;
    fibreMinG: number;
    sodiumMaxMg: number;
};

/** As serialised by App\Modules\Profile\Data\DailyTargets (whole numbers). */
export type DailyTargets = {
    kcal: number;
    proteinG: number;
    carbsG: number;
    fatG: number;
};

/** As serialised by App\Modules\Nutrition\Data\DayProgress. */
export type DayProgress = {
    eaten: NutritionTotals;
    /** Null without a complete profile. */
    targets: DailyTargets | null;
    /** Target minus eaten (negative = over); null without targets. */
    remaining: NutritionTotals | null;
    /** Eaten kcal as a percent of the target, not capped; null without targets. */
    kcalPercent: number | null;
};

/** As serialised by App\Modules\Nutrition\Data\MealItemData; kcal and macros are totals for the quantity eaten. */
export type MealItem = {
    id: number;
    name: string;
    quantity: number;
    unit: string | null;
    kcal: number;
    proteinG: number;
    carbsG: number;
    fatG: number;
    /** Sugar, added sugar and fibre in grams and sodium in mg; null when not known. */
    sugarG: number | null;
    addedSugarG: number | null;
    fibreG: number | null;
    sodiumMg: number | null;
    /** The model's confidence from 0 to 1; null when not from an AI estimate. */
    aiConfidence: number | null;
    /** The AI's portion and per-number notes; null when there are none. */
    aiReasoning: FoodReasoning | null;
};

/** As serialised by App\Modules\Nutrition\Data\MealData. */
/** Where a meal estimate is saved by itself once its sheet is closed. */
export type BackgroundTarget = {
    meal_type: MealType;
    eaten_on: string;
    client_key: string;
};

/** A meal estimate going on after its sheet closed, shown under its meal until the meal is saved. */
export type BackgroundEstimate = {
    id: number;
    mealType: MealType;
    status: 'pending' | 'failed';
    /** The failure sentence, already translated, when failed. */
    message: string | null;
    /** ISO 8601. */
    startedAt: string;
};

export type Meal = {
    id: number;
    /** Y-m-d */
    eatenOn: string;
    mealType: MealType;
    source: MealSource;
    notes: string | null;
    /** Whether the meal has a photo (served by MealPhotoController.show). */
    hasPhoto: boolean;
    items: MealItem[];
    totals: NutritionTotals;
};

/** As serialised by App\Modules\Nutrition\Data\SavedFoodData; kcal and macros are for one serving. */
export type SavedFood = {
    id: number;
    name: string;
    servingQuantity: number;
    servingUnit: string | null;
    kcal: number;
    proteinG: number;
    carbsG: number;
    fatG: number;
    /** Sugar, added sugar and fibre in grams and sodium in mg; null when not known. */
    sugarG: number | null;
    addedSugarG: number | null;
    fibreG: number | null;
    sodiumMg: number | null;
};

/** One food row of the meal form, as posted in foods[N] (snake_case, strings as typed). */
export type FoodDraft = {
    name: string;
    quantity: string;
    unit: string;
    kcal: string;
    protein_g: string;
    carbs_g: string;
    fat_g: string;
    /** Sugar, added sugar and fibre in grams and sodium in mg, as typed; '' or absent when not known. */
    sugar_g?: string;
    added_sugar_g?: string;
    fibre_g?: string;
    sodium_mg?: string;
    /** The AI estimate's confidence from 0 to 1 as a string; '' or absent when typed in. */
    ai_confidence?: string;
    /** The AI's notes on this row's numbers; null or absent when there are none (or the row was retyped). */
    ai_reasoning?: FoodReasoning | null;
    /** Where the row's numbers came from: the AI estimate or the user's own foods and history; client-only. */
    origin?: 'ai' | 'yours';
};

/** As serialised by App\Modules\Nutrition\Data\PastFoodData; kcal and macros are totals for the quantity eaten. */
export type PastFood = {
    name: string;
    quantity: number;
    unit: string | null;
    kcal: number;
    proteinG: number;
    carbsG: number;
    fatG: number;
    /** Sugar, added sugar and fibre in grams and sodium in mg; null when not known. */
    sugarG: number | null;
    addedSugarG: number | null;
    fibreG: number | null;
    sodiumMg: number | null;
};

/** A distinct food from the history, as last logged, with how often it was logged. */
export type HistoryFood = { food: PastFood; uses: number };

/** A meal logged again and again: the latest meal's foods and how many times in the last 30 days. */
export type UsualMeal = { foods: PastFood[]; kcal: number; times: number };

export type UsualMeals = Record<MealType, UsualMeal[]>;

/** One entry of the describe box's suggestion list. */
export type Suggestion =
    | { kind: 'saved'; food: SavedFood }
    | { kind: 'past'; food: PastFood };

/** As serialised by App\Modules\Nutrition\Data\TrendDay; a day without food has null values. */
export type TrendDay = {
    date: string;
    kcal: number | null;
    proteinG: number | null;
};

/** One chart point: a day and its value, null for a day without food. */
export type TrendPoint = { date: string; value: number | null };

/** As serialised by App\Modules\Nutrition\Data\TrendAverages (per logged day; extras over the days that know them). */
export type TrendAverages = {
    kcal: number | null;
    proteinG: number | null;
    addedSugarG: number | null;
    addedSugarDays: number;
    fibreG: number | null;
    fibreDays: number;
    sodiumMg: number | null;
    sodiumDays: number;
    sodiumDaysOver: number;
};

export type FoodTrendRange = '7d' | '30d' | '90d';

/** As serialised by App\Modules\Nutrition\Data\FoodTrendsData. */
export type FoodTrends = {
    range: FoodTrendRange;
    from: string;
    to: string;
    days: TrendDay[];
    loggedDays: number;
    targets: DailyTargets | null;
    limits: NutrientLimits;
    averages: TrendAverages;
};

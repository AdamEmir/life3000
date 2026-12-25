import type { FoodEstimate } from '@/types/llm';
import type {
    FoodDraft,
    MealType,
    PastFood,
    SavedFood,
} from '@/types/nutrition';

/** The meal types in their order within a day (MealType::rank). */
export const MEAL_TYPES: readonly MealType[] = [
    'breakfast',
    'lunch',
    'dinner',
    'snack',
];

/** Translation keys of the meal types; translate where they are rendered. */
export const MEAL_TYPE_LABELS: Record<MealType, string> = {
    breakfast: 'Breakfast',
    lunch: 'Lunch',
    dinner: 'Dinner',
    snack: 'Snack',
};

/**
 * A v4 UUID for a meal's client key. Built from crypto.getRandomValues: crypto.randomUUID exists only in a secure
 * context, and Herd serves the app over plain http.
 */
export function newClientKey(): string {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40; // version 4
    bytes[8] = (bytes[8] & 0x3f) | 0x80; // variant 10xx
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join(
        '',
    );

    return [
        hex.slice(0, 8),
        hex.slice(8, 12),
        hex.slice(12, 16),
        hex.slice(16, 20),
        hex.slice(20),
    ].join('-');
}

/** An empty food row: one of nothing yet. */
export function blankFood(): FoodDraft {
    return {
        name: '',
        quantity: '1',
        unit: '',
        kcal: '',
        protein_g: '',
        carbs_g: '',
        fat_g: '',
    };
}

/** A number rounded half up to `places` decimals (round(2.345, 1) is 2.3, round(0.25, 1) is 0.3). */
export function round(value: number, places: number): number {
    const factor = 10 ** places;

    return Math.round(value * factor) / factor;
}

/** A nutrient that may be unknown, times `servings`; null stays null. */
function scaled(value: number | null, servings: number): number | null {
    return value === null ? null : servings * value;
}

/**
 * A food row from a saved food: `servings` servings of it. Quantity is servings × the serving size (2 dp), kcal is
 * rounded to a whole number and grams to 1 dp; name and unit are copied.
 */
export function foodFromSaved(food: SavedFood, servings: number): FoodDraft {
    return {
        name: food.name,
        quantity: String(round(servings * food.servingQuantity, 2)),
        unit: food.servingUnit ?? '',
        kcal: String(Math.round(servings * food.kcal)),
        protein_g: String(round(servings * food.proteinG, 1)),
        carbs_g: String(round(servings * food.carbsG, 1)),
        fat_g: String(round(servings * food.fatG, 1)),
        sugar_g: knownGrams(scaled(food.sugarG, servings)),
        added_sugar_g: knownGrams(scaled(food.addedSugarG, servings)),
        fibre_g: knownGrams(scaled(food.fibreG, servings)),
        sodium_mg:
            food.sodiumMg === null
                ? ''
                : String(Math.round(servings * food.sodiumMg)),
        origin: 'yours',
    };
}

/** A food row from a past meal's food, whose numbers are already totals for the quantity eaten. */
export function foodFromPast(food: PastFood): FoodDraft {
    return {
        name: food.name,
        quantity: String(round(food.quantity, 2)),
        unit: food.unit ?? '',
        kcal: String(Math.round(food.kcal)),
        protein_g: String(round(food.proteinG, 1)),
        carbs_g: String(round(food.carbsG, 1)),
        fat_g: String(round(food.fatG, 1)),
        sugar_g: knownGrams(food.sugarG),
        added_sugar_g: knownGrams(food.addedSugarG),
        fibre_g: knownGrams(food.fibreG),
        sodium_mg:
            food.sodiumMg === null ? '' : String(Math.round(food.sodiumMg)),
        origin: 'yours',
    };
}

/** A food row as posted: without the client-only `origin`. */
export function toPostedFood(food: FoodDraft): Omit<FoodDraft, 'origin'> {
    const { origin: _origin, ...posted } = food;

    return posted;
}

/** Below this AI confidence a food row is marked "Check this". */
export const LOW_CONFIDENCE = 0.6;

/**
 * A food row from an AI estimate: its numbers as strings (kcal and sodium whole, grams 1 dp, quantity 2 dp, as the
 * server clamped them), unit '' when none, a nutrient the model could not tell as '', its confidence kept in ai_confidence ('' when the model gave none) and its notes
 * in ai_reasoning.
 */
export function foodFromEstimate(food: FoodEstimate): FoodDraft {
    return {
        name: food.name,
        quantity: String(round(food.quantity, 2)),
        unit: food.unit ?? '',
        kcal: String(Math.round(food.kcal)),
        protein_g: String(round(food.proteinG, 1)),
        carbs_g: String(round(food.carbsG, 1)),
        fat_g: String(round(food.fatG, 1)),
        sugar_g: knownGrams(food.sugarG),
        added_sugar_g: knownGrams(food.addedSugarG),
        fibre_g: knownGrams(food.fibreG),
        sodium_mg:
            food.sodiumMg === null ? '' : String(Math.round(food.sodiumMg)),
        ai_confidence: food.confidence === null ? '' : String(food.confidence),
        ai_reasoning: food.reasoning,
        origin: 'ai',
    };
}

/** Grams that may be unknown as a string (1 dp); '' when null. */
export function knownGrams(grams: number | null): string {
    return grams === null ? '' : String(round(grams, 1));
}

/** Whether a row's AI confidence is set and below LOW_CONFIDENCE. */
export function isLowConfidence(food: FoodDraft): boolean {
    const confidence = food.ai_confidence ?? '';

    return confidence !== '' && Number(confidence) < LOW_CONFIDENCE;
}

/**
 * Kcal as typed, read the way the server reads it (App\Support\NumberInput::integer, then the integer rule): "1,200",
 * "1.200" and "1 200" are 1200; anything that is not a whole number is null, and so is a leading zero ("0,500",
 * "007"), which the server refuses too.
 */
export function parseKcal(text: string): number | null {
    let value = text.trim();

    if (/^[1-9]\d{0,2}([.,\s]\d{3})+$/u.test(value)) {
        value = value.replace(/[.,\s]/gu, '');
    }

    return /^(0|[1-9]\d*)$/.test(value) ? Number(value) : null;
}

/**
 * A decimal as typed, read the way the server reads it (App\Support\NumberInput::decimal): "1,250.50" is
 * thousands (1250.5) and "180,50" a decimal comma (180.5); anything that is not a plain decimal is null.
 */
export function parseDecimal(text: string): number | null {
    let value = text.trim();

    if (/^[1-9]\d{0,2}(,\d{3})+(\.\d+)?$/.test(value)) {
        value = value.replace(/,/g, '');
    } else if (/^\d+,\d{1,2}$/.test(value)) {
        value = value.replace(',', '.');
    }

    return /^\d+(\.\d+)?$/.test(value) ? Number(value) : null;
}

/** Whole kcal, grouped in the user's locale ("1,130"). */
export function formatKcal(kcal: number, locale: string): string {
    return new Intl.NumberFormat(locale, { maximumFractionDigits: 0 }).format(
        kcal,
    );
}

/** A quantity with at most two decimals ("1", "0.25"). */
export function formatQuantity(quantity: number, locale: string): string {
    return new Intl.NumberFormat(locale, { maximumFractionDigits: 2 }).format(
        quantity,
    );
}

/** Grams with at most one decimal ("28.5", "140"). */
export function formatGrams(grams: number, locale: string): string {
    return new Intl.NumberFormat(locale, { maximumFractionDigits: 1 }).format(
        grams,
    );
}

/** One limit-or-goal row of the extra nutrients (added sugar, fibre, sodium); shared by the Food page and Trends. */
export type NutrientRow = {
    key: 'added-sugar' | 'fibre' | 'sodium';
    /** Translation key of the label. */
    label: string;
    /** Null when unknown: never shown as 0. */
    value: number | null;
    unit: 'g' | 'mg';
    target: number;
    /** Over a limit, or under a goal: the bad side. */
    bad: boolean;
    /** Translation key of the status; null when the value is unknown. */
    status: string | null;
    /** Bar fill, 0 to 100. */
    width: number;
    /** Only a limit turns its bar red when full; a full fibre bar is the good one. */
    barBad: boolean;
};

/** What a nutrient row says when it has no amount: no food at all, or foods without that nutrient. */
export function missingNutrientLabel(foodCount: number): string {
    return foodCount === 0
        ? 'No food logged'
        : "Not known for this day's foods";
}

/**
 * The added sugar, fibre and sodium rows for some amounts against the limits. Exactly at a limit is not over it,
 * and exactly at the fibre goal meets it.
 */
export function nutrientRows(
    values: {
        addedSugarG: number | null;
        fibreG: number | null;
        sodiumMg: number | null;
    },
    limits: { addedSugarMaxG: number; fibreMinG: number; sodiumMaxMg: number },
): NutrientRow[] {
    const row = (
        key: NutrientRow['key'],
        label: string,
        value: number | null,
        unit: 'g' | 'mg',
        target: number,
        kind: 'limit' | 'goal',
    ): NutrientRow => {
        const bad =
            value !== null &&
            (kind === 'limit' ? value > target : value < target);

        return {
            key,
            label,
            value,
            unit,
            target,
            bad,
            status:
                value === null
                    ? null
                    : kind === 'limit'
                      ? bad
                          ? 'Over the limit'
                          : 'Under the limit'
                      : bad
                        ? 'Below the goal'
                        : 'Goal met',
            width:
                value === null || target <= 0
                    ? 0
                    : Math.min(100, (value / target) * 100),
            barBad: bad && kind === 'limit',
        };
    };

    return [
        row(
            'added-sugar',
            'Added sugar',
            values.addedSugarG,
            'g',
            limits.addedSugarMaxG,
            'limit',
        ),
        row('fibre', 'Fibre', values.fibreG, 'g', limits.fibreMinG, 'goal'),
        row(
            'sodium',
            'Sodium',
            values.sodiumMg,
            'mg',
            limits.sodiumMaxMg,
            'limit',
        ),
    ];
}

/** A row's amount in the user's locale: mg as whole numbers, grams with at most one decimal. */
export function formatNutrient(
    unit: 'g' | 'mg',
    value: number,
    locale: string,
): string {
    return unit === 'mg'
        ? formatKcal(value, locale)
        : formatGrams(value, locale);
}

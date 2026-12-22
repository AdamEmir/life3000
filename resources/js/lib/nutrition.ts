import type { FoodEstimate } from '@/types/llm';
import type { FoodDraft, MealType, SavedFood } from '@/types/nutrition';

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

const round = (value: number, places: number) => {
    const factor = 10 ** places;

    return Math.round(value * factor) / factor;
};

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
    };
}

/** Below this AI confidence a food row is marked "Check this". */
export const LOW_CONFIDENCE = 0.6;

/**
 * A food row from an AI estimate: its numbers as strings (kcal whole, grams 1 dp, quantity 2 dp, as the server
 * clamped them), unit '' when none, and its confidence kept in ai_confidence ('' when the model gave none).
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
        ai_confidence: food.confidence === null ? '' : String(food.confidence),
    };
}

/** Whether a row's AI confidence is set and below LOW_CONFIDENCE. */
export function isLowConfidence(food: FoodDraft): boolean {
    const confidence = food.ai_confidence ?? '';

    return confidence !== '' && Number(confidence) < LOW_CONFIDENCE;
}

/**
 * Kcal as typed, read the way the server reads it (App\Support\NumberInput::integer): "1,200", "1.200" and
 * "1 200" are 1200; anything that is not a whole number is null.
 */
export function parseKcal(text: string): number | null {
    let value = text.trim();

    if (/^\d{1,3}([.,\s]\d{3})+$/u.test(value)) {
        value = value.replace(/[.,\s]/gu, '');
    }

    return /^\d+$/.test(value) ? Number(value) : null;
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

import { parseDecimal, parseKcal, round } from '@/lib/nutrition';
import type { FoodDraft } from '@/types/nutrition';

/** The portion multipliers the meal form offers, smallest first; 1 is the amounts as estimated or typed. */
export const PORTION_FACTORS = [0.5, 1, 1.5, 2] as const;

/** One of PORTION_FACTORS. */
export type PortionFactor = (typeof PORTION_FACTORS)[number];

/** The visible text of each factor: symbols, the same in every language (never translated). */
export const PORTION_TEXT: Record<PortionFactor, string> = {
    0.5: '½×',
    1: '1×',
    1.5: '1½×',
    2: '2×',
};

/** Translation keys naming each factor for screen readers; translate where they are rendered. */
export const PORTION_LABELS: Record<PortionFactor, string> = {
    0.5: 'Half portion',
    1: 'Normal portion',
    1.5: 'One and a half portions',
    2: 'Double portion',
};

/**
 * The numbers of a food row that a portion scales, as typed, and the scale of its AI notes (null when it has none).
 * The meal form keeps one per row as the 1× base, so every factor is worked out from it and never from a scaled row.
 */
export type PortionBase = Pick<
    FoodDraft,
    'quantity' | 'kcal' | 'protein_g' | 'carbs_g' | 'fat_g'
> & { reasoningScale: number | null };

/** A row's five numbers as typed and its notes' scale (null when the row has no AI notes). */
export function portionBase(food: FoodDraft): PortionBase {
    return {
        quantity: food.quantity,
        kcal: food.kcal,
        protein_g: food.protein_g,
        carbs_g: food.carbs_g,
        fat_g: food.fat_g,
        reasoningScale: food.ai_reasoning ? food.ai_reasoning.scale : null,
    };
}

/**
 * The base at `factor`. Factor 1 is an exact copy of the base (so going back to 1× restores what was typed). Kcal is
 * rounded to a whole number, grams to 1 dp and quantity to 2 dp (at least 0.01); a blank or unreadable value, or a
 * quantity that is not above 0, is returned unchanged. The notes' scale is multiplied too (4 dp) and kept within 0.01 to
 * 100, the range the server accepts. Nothing else is clamped to the meal ranges: the server's rules judge the result
 * on Save.
 */
export function scalePortion(
    base: PortionBase,
    factor: PortionFactor,
): PortionBase {
    if (factor === 1) {
        return { ...base };
    }

    const kcal = parseKcal(base.kcal);
    const quantity = parseDecimal(base.quantity);

    const grams = (text: string) => {
        const value = parseDecimal(text);

        return value === null ? text : String(round(value * factor, 1));
    };

    return {
        quantity:
            quantity === null || quantity <= 0
                ? base.quantity
                : String(Math.max(0.01, round(quantity * factor, 2))),
        kcal: kcal === null ? base.kcal : String(Math.round(kcal * factor)),
        protein_g: grams(base.protein_g),
        carbs_g: grams(base.carbs_g),
        fat_g: grams(base.fat_g),
        reasoningScale:
            base.reasoningScale === null
                ? null
                : Math.min(
                      100,
                      Math.max(0.01, round(base.reasoningScale * factor, 4)),
                  ),
    };
}

/**
 * A copy of `food` with the five numbers of `numbers`; name and unit are kept. When the food has AI notes, their
 * scale becomes `numbers.reasoningScale` (1 when that is null).
 */
export function applyPortion(food: FoodDraft, numbers: PortionBase): FoodDraft {
    return {
        ...food,
        quantity: numbers.quantity,
        kcal: numbers.kcal,
        protein_g: numbers.protein_g,
        carbs_g: numbers.carbs_g,
        fat_g: numbers.fat_g,
        ...(food.ai_reasoning
            ? {
                  ai_reasoning: {
                      ...food.ai_reasoning,
                      scale: numbers.reasoningScale ?? 1,
                  },
              }
            : {}),
    };
}

/** A notes scale with at most two decimals, in the user's locale ("1.5", "0.75"). */
export function formatScale(scale: number, locale: string): string {
    return new Intl.NumberFormat(locale, { maximumFractionDigits: 2 }).format(
        scale,
    );
}

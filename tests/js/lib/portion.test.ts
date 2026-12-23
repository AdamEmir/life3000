import { describe, expect, it } from 'vite-plus/test';
import {
    applyPortion,
    formatScale,
    PORTION_FACTORS,
    PORTION_LABELS,
    PORTION_TEXT,
    portionBase,
    scalePortion,
} from '@/lib/portion';
import type { PortionBase } from '@/lib/portion';
import type { FoodReasoning } from '@/types/llm';
import type { FoodDraft } from '@/types/nutrition';

const reasoning: FoodReasoning = {
    portion: '1 plate',
    kcal: 'rice and sambal',
    protein: null,
    carbs: null,
    fat: null,
    scale: 1,
};

const food: FoodDraft = {
    name: 'Nasi lemak',
    quantity: '1',
    unit: 'plate',
    kcal: '645',
    protein_g: '12.3',
    carbs_g: '80',
    fat_g: '30.5',
    ai_confidence: '0.8',
    ai_reasoning: reasoning,
};

const base: PortionBase = {
    quantity: '1',
    kcal: '645',
    protein_g: '12.3',
    carbs_g: '80',
    fat_g: '30.5',
    reasoningScale: 1,
};

describe('portion factors', () => {
    it('offers ½×, 1×, 1½× and 2×, each with text and a label', () => {
        expect(PORTION_FACTORS).toEqual([0.5, 1, 1.5, 2]);
        for (const factor of PORTION_FACTORS) {
            expect(PORTION_TEXT[factor]).toBeTruthy();
            expect(PORTION_LABELS[factor]).toBeTruthy();
        }
    });
});

describe('portionBase', () => {
    it('takes the five numbers as typed and the notes scale', () => {
        expect(portionBase(food)).toEqual(base);
        expect(
            portionBase({ ...food, ai_reasoning: { ...reasoning, scale: 1.5 } })
                .reasoningScale,
        ).toBe(1.5);
    });

    it('has no notes scale for a row without notes', () => {
        expect(
            portionBase({ ...food, ai_reasoning: null }).reasoningScale,
        ).toBeNull();
        expect(
            portionBase({ ...food, ai_reasoning: undefined }).reasoningScale,
        ).toBeNull();
    });
});

describe('scalePortion', () => {
    it('returns an equal copy at 1×, never the same object', () => {
        const odd = { ...base, kcal: '1,200', protein_g: 'abc' };
        const copy = scalePortion(odd, 1);

        expect(copy).toEqual(odd);
        expect(copy).not.toBe(odd);
    });

    it('doubles and halves, rounding kcal whole, grams to 1 dp and quantity to 2 dp', () => {
        expect(scalePortion(base, 2)).toEqual({
            quantity: '2',
            kcal: '1290',
            protein_g: '24.6',
            carbs_g: '160',
            fat_g: '61',
            reasoningScale: 2,
        });
        expect(scalePortion(base, 0.5)).toEqual({
            quantity: '0.5',
            kcal: '323',
            protein_g: '6.2',
            carbs_g: '40',
            fat_g: '15.3',
            reasoningScale: 0.5,
        });
        expect(scalePortion({ ...base, quantity: '1.25' }, 1.5).quantity).toBe(
            '1.88',
        );
    });

    it('reads typed numbers the way the server does', () => {
        const typed = {
            ...base,
            kcal: '1,200',
            protein_g: '12,5',
            carbs_g: '1,250.5',
        };

        expect(scalePortion(typed, 2)).toMatchObject({
            kcal: '2400',
            protein_g: '25',
            carbs_g: '2501',
        });
    });

    it('leaves a blank or unreadable value as typed', () => {
        const typed = {
            ...base,
            kcal: '',
            protein_g: '',
            carbs_g: 'lots',
            fat_g: '-3',
        };

        expect(scalePortion(typed, 2)).toMatchObject({
            kcal: '',
            protein_g: '',
            carbs_g: 'lots',
            fat_g: '-3',
        });
        expect(scalePortion({ ...base, kcal: '0,500' }, 2).kcal).toBe('0,500');
    });

    it('scales zero to zero', () => {
        expect(
            scalePortion({ ...base, kcal: '0', protein_g: '0' }, 2),
        ).toMatchObject({ kcal: '0', protein_g: '0' });
    });

    it('leaves a quantity that is not above zero unchanged', () => {
        expect(scalePortion({ ...base, quantity: '0' }, 2).quantity).toBe('0');
        expect(scalePortion({ ...base, quantity: '' }, 2).quantity).toBe('');
    });

    it('keeps a halved quantity at least 0.01', () => {
        expect(scalePortion({ ...base, quantity: '0.01' }, 0.5).quantity).toBe(
            '0.01',
        );
        expect(scalePortion({ ...base, quantity: '0.03' }, 0.5).quantity).toBe(
            '0.02',
        );
    });

    it('keeps the notes scale between 0.01 and 100, at 4 dp', () => {
        expect(
            scalePortion({ ...base, reasoningScale: 80 }, 2).reasoningScale,
        ).toBe(100);
        expect(
            scalePortion({ ...base, reasoningScale: 0.015 }, 0.5)
                .reasoningScale,
        ).toBe(0.01);
        expect(
            scalePortion({ ...base, reasoningScale: 0.3333 }, 1.5)
                .reasoningScale,
        ).toBe(0.5);
        expect(
            scalePortion({ ...base, reasoningScale: null }, 2).reasoningScale,
        ).toBeNull();
    });

    it('restores what was typed at 1×, which is why the form scales from the base and never a scaled row', () => {
        const odd = { ...base, protein_g: '12.34' };

        // Scaling a scaled row drifts: 12.34 → 24.7 (1 dp) → 12.35 → 12.4.
        expect(scalePortion(scalePortion(odd, 2), 0.5).protein_g).toBe('12.4');
        expect(scalePortion(odd, 1).protein_g).toBe('12.34');
    });
});

describe('the other nutrients', () => {
    it('scales sugar, fibre and sodium too, and leaves an unknown one blank', () => {
        const withNutrients: PortionBase = {
            ...base,
            sugar_g: '4.5',
            added_sugar_g: '',
            fibre_g: '2',
            sodium_mg: '650',
        };

        expect(scalePortion(withNutrients, 1.5)).toMatchObject({
            sugar_g: '6.8',
            added_sugar_g: '',
            fibre_g: '3',
            sodium_mg: '975',
        });
        expect(scalePortion(withNutrients, 1)).toEqual(withNutrients);
    });

    it('carries them onto the row', () => {
        const row: FoodDraft = { ...food, sugar_g: '4', sodium_mg: '500' };
        const scaled = applyPortion(row, scalePortion(portionBase(row), 2));

        expect(scaled).toMatchObject({ sugar_g: '8', sodium_mg: '1000' });
    });
});

describe('applyPortion', () => {
    it('sets the five numbers and the notes scale, keeping name, unit and confidence', () => {
        const scaled = applyPortion(food, scalePortion(base, 2));

        expect(scaled).toEqual({
            ...food,
            quantity: '2',
            kcal: '1290',
            protein_g: '24.6',
            carbs_g: '160',
            fat_g: '61',
            ai_reasoning: { ...reasoning, scale: 2 },
        });
        expect(food.kcal).toBe('645');
        expect(reasoning.scale).toBe(1);
    });

    it('sets the notes scale to 1 when the numbers carry none', () => {
        expect(
            applyPortion(food, { ...base, reasoningScale: null }).ai_reasoning
                ?.scale,
        ).toBe(1);
    });

    it('adds no notes to a row without them', () => {
        expect(
            applyPortion({ ...food, ai_reasoning: null }, scalePortion(base, 2))
                .ai_reasoning,
        ).toBeNull();
        expect(
            'ai_reasoning' in applyPortion(blank(), scalePortion(base, 2)),
        ).toBe(false);
    });
});

describe('formatScale', () => {
    it('shows at most two decimals in the locale', () => {
        expect(formatScale(1.5, 'en')).toBe('1.5');
        expect(formatScale(0.75, 'en')).toBe('0.75');
        expect(formatScale(0.3333, 'en')).toBe('0.33');
        expect(formatScale(2, 'ms')).toBe('2');
        expect(formatScale(1.5, 'de')).toBe('1,5');
    });
});

function blank(): FoodDraft {
    return {
        name: 'x',
        quantity: '1',
        unit: '',
        kcal: '1',
        protein_g: '',
        carbs_g: '',
        fat_g: '',
    };
}

import { describe, expect, it } from 'vite-plus/test';
import {
    blankFood,
    foodFromEstimate,
    foodFromPast,
    foodFromSaved,
    formatGrams,
    formatKcal,
    formatQuantity,
    isLowConfidence,
    LOW_CONFIDENCE,
    MEAL_TYPE_LABELS,
    MEAL_TYPES,
    newClientKey,
    parseDecimal,
    parseKcal,
    round,
    toPostedFood,
} from '@/lib/nutrition';
import type { FoodEstimate } from '@/types/llm';
import type { PastFood, SavedFood } from '@/types/nutrition';

describe('meal types', () => {
    it('lists the types in day order, each with a label', () => {
        expect(MEAL_TYPES).toEqual(['breakfast', 'lunch', 'dinner', 'snack']);
        expect(Object.keys(MEAL_TYPE_LABELS).sort()).toEqual(
            [...MEAL_TYPES].sort(),
        );
    });
});

describe('newClientKey', () => {
    it('makes a version 4 UUID', () => {
        for (let i = 0; i < 50; i++) {
            expect(newClientKey()).toMatch(
                /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/,
            );
        }
    });

    it('makes a new key each time', () => {
        const keys = new Set(Array.from({ length: 200 }, newClientKey));

        expect(keys.size).toBe(200);
    });
});

describe('blankFood', () => {
    it('is one of nothing, and a fresh object each time', () => {
        const food = blankFood();

        expect(food).toEqual({
            name: '',
            quantity: '1',
            unit: '',
            kcal: '',
            protein_g: '',
            carbs_g: '',
            fat_g: '',
        });
        food.name = 'changed';
        expect(blankFood().name).toBe('');
    });
});

describe('round', () => {
    it('rounds half up to the given places', () => {
        expect(round(2.345, 1)).toBe(2.3);
        expect(round(0.25, 1)).toBe(0.3);
        expect(round(1234.5678, 2)).toBe(1234.57);
        expect(round(2.5, 0)).toBe(3);
    });

    it('keeps zero and whole numbers as they are', () => {
        expect(round(0, 2)).toBe(0);
        expect(round(42, 1)).toBe(42);
    });

    it('rounds negative halves up, towards zero', () => {
        expect(round(-0.25, 1)).toBe(-0.2);
        expect(round(-2.5, 0)).toBe(-2);
    });

    it('works on the binary value, so 1.005 (really 1.00499…) rounds down', () => {
        expect(round(1.005, 2)).toBe(1);
    });
});

describe('parseKcal', () => {
    it('reads whole numbers, trimmed', () => {
        expect(parseKcal('0')).toBe(0);
        expect(parseKcal('450')).toBe(450);
        expect(parseKcal('  450 ')).toBe(450);
    });

    it('reads thousands grouped with a comma, a dot or a space', () => {
        expect(parseKcal('1,200')).toBe(1200);
        expect(parseKcal('1.200')).toBe(1200);
        expect(parseKcal('1 200')).toBe(1200);
        expect(parseKcal('1 200')).toBe(1200);
        expect(parseKcal('12,000,000')).toBe(12000000);
    });

    it('refuses anything that is not a whole number', () => {
        for (const text of [
            '',
            ' ',
            '1.5',
            '1,20',
            '1,2000',
            '-5',
            'abc',
            '5 kcal',
            '1e3',
        ]) {
            expect(parseKcal(text), text).toBeNull();
        }
    });

    // NumberInput::integer only regroups "1–3 digits, not starting with 0", and the server's integer rule
    // (filter_var) refuses leading zeros, so the server refuses all of these; the form must not count them.
    it('refuses a grouping or a number with a leading zero, like the server', () => {
        for (const text of ['0,500', '0.500', '012,345', '007', '00']) {
            expect(parseKcal(text), text).toBeNull();
        }
    });
});

describe('parseDecimal', () => {
    it('reads plain decimals, trimmed', () => {
        expect(parseDecimal('0')).toBe(0);
        expect(parseDecimal('2.5')).toBe(2.5);
        expect(parseDecimal(' 2.5 ')).toBe(2.5);
    });

    it('reads thousands with a comma and a decimal comma', () => {
        expect(parseDecimal('1,250.50')).toBe(1250.5);
        expect(parseDecimal('1,234')).toBe(1234);
        expect(parseDecimal('1,000,000.5')).toBe(1000000.5);
        expect(parseDecimal('180,50')).toBe(180.5);
        expect(parseDecimal('180,5')).toBe(180.5);
        expect(parseDecimal('0,5')).toBe(0.5);
    });

    it('refuses anything that is not a plain decimal', () => {
        for (const text of [
            '',
            '.5',
            '5.',
            '-1',
            '1e3',
            '0,500',
            '01,250',
            '1.250,50',
            '1,2,3',
            'abc',
        ]) {
            expect(parseDecimal(text), text).toBeNull();
        }
    });
});

describe('foodFromSaved', () => {
    const rice: SavedFood = {
        id: 1,
        name: 'Nasi lemak',
        servingQuantity: 1.5,
        servingUnit: 'plate',
        kcal: 644.6,
        proteinG: 12.34,
        carbsG: 80.05,
        fatG: 30,
        sugarG: null,
        addedSugarG: null,
        fibreG: null,
        sodiumMg: null,
    };

    it('scales a saved food to the servings, rounding each number', () => {
        expect(foodFromSaved(rice, 2)).toEqual({
            name: 'Nasi lemak',
            quantity: '3',
            unit: 'plate',
            kcal: '1289',
            protein_g: '24.7',
            carbs_g: '160.1',
            fat_g: '60',
            sugar_g: '',
            added_sugar_g: '',
            fibre_g: '',
            sodium_mg: '',
            origin: 'yours',
        });
    });

    it('gives zeros for zero servings and an empty unit for none', () => {
        expect(foodFromSaved({ ...rice, servingUnit: null }, 0)).toEqual({
            name: 'Nasi lemak',
            quantity: '0',
            unit: '',
            kcal: '0',
            protein_g: '0',
            carbs_g: '0',
            fat_g: '0',
            sugar_g: '',
            added_sugar_g: '',
            fibre_g: '',
            sodium_mg: '',
            origin: 'yours',
        });
    });

    it('foodFromSaved scales the extra nutrients', () => {
        const food = foodFromSaved(
            {
                ...rice,
                kcal: 200,
                sugarG: 4.2,
                addedSugarG: null,
                fibreG: 1.5,
                sodiumMg: 333,
            },
            1.5,
        );

        expect(food.sugar_g).toBe('6.3');
        expect(food.added_sugar_g).toBe('');
        expect(food.fibre_g).toBe('2.3');
        expect(food.sodium_mg).toBe('500');
    });

    it('keeps two decimals of a fractional serving quantity', () => {
        expect(
            foodFromSaved({ ...rice, servingQuantity: 1 / 3 }, 0.5).quantity,
        ).toBe('0.17');
    });
});

describe('foodFromEstimate', () => {
    const estimate: FoodEstimate = {
        name: 'Roti canai',
        quantity: 2,
        unit: null,
        kcal: 601.6,
        proteinG: 10.25,
        carbsG: 70,
        fatG: 25.04,
        sugarG: 3.04,
        addedSugarG: null,
        fibreG: 2,
        sodiumMg: 650,
        confidence: 0.45,
        reasoning: null,
    };

    it('turns the numbers into rounded strings and keeps the confidence and notes', () => {
        expect(foodFromEstimate(estimate)).toEqual({
            name: 'Roti canai',
            quantity: '2',
            unit: '',
            kcal: '602',
            protein_g: '10.3',
            carbs_g: '70',
            fat_g: '25',
            sugar_g: '3',
            added_sugar_g: '',
            fibre_g: '2',
            sodium_mg: '650',
            ai_confidence: '0.45',
            ai_reasoning: null,
            origin: 'ai',
        });
    });

    it('leaves the confidence empty when the model gave none', () => {
        expect(
            foodFromEstimate({ ...estimate, confidence: null }).ai_confidence,
        ).toBe('');
        expect(
            foodFromEstimate({ ...estimate, confidence: 0 }).ai_confidence,
        ).toBe('0');
    });
});

describe('foodFromPast', () => {
    const past: PastFood = {
        name: 'Teh tarik',
        quantity: 2,
        unit: 'cup',
        kcal: 240.4,
        proteinG: 4.26,
        carbsG: 38,
        fatG: 7,
        sugarG: null,
        addedSugarG: null,
        fibreG: null,
        sodiumMg: null,
    };

    it('foodFromPast copies the extra nutrients', () => {
        const food = foodFromPast({
            ...past,
            sugarG: 12,
            addedSugarG: 8.5,
            fibreG: null,
            sodiumMg: 640,
        });

        expect(food.sugar_g).toBe('12');
        expect(food.added_sugar_g).toBe('8.5');
        expect(food.fibre_g).toBe('');
        expect(food.sodium_mg).toBe('640');
    });

    it('turns the numbers into strings and marks the row as yours', () => {
        expect(foodFromPast(past)).toEqual({
            name: 'Teh tarik',
            quantity: '2',
            unit: 'cup',
            kcal: '240',
            protein_g: '4.3',
            carbs_g: '38',
            fat_g: '7',
            sugar_g: '',
            added_sugar_g: '',
            fibre_g: '',
            sodium_mg: '',
            origin: 'yours',
        });
        expect(foodFromPast({ ...past, unit: null }).unit).toBe('');
    });
});

describe('toPostedFood', () => {
    it('toPostedFood strips origin', () => {
        const posted = toPostedFood({ ...blankFood(), origin: 'ai' });

        expect(posted).toEqual(blankFood());
        expect('origin' in posted).toBe(false);
    });
});

describe('isLowConfidence', () => {
    const food = blankFood();

    it('is true only for a set confidence below the threshold', () => {
        expect(LOW_CONFIDENCE).toBe(0.6);
        expect(isLowConfidence({ ...food, ai_confidence: '0.59' })).toBe(true);
        expect(isLowConfidence({ ...food, ai_confidence: '0' })).toBe(true);
        expect(isLowConfidence({ ...food, ai_confidence: '0.6' })).toBe(false);
        expect(isLowConfidence({ ...food, ai_confidence: '1' })).toBe(false);
    });

    it('is false for a typed-in row', () => {
        expect(isLowConfidence(food)).toBe(false);
        expect(isLowConfidence({ ...food, ai_confidence: '' })).toBe(false);
    });
});

describe('formatting', () => {
    it('groups kcal and drops decimals', () => {
        expect(formatKcal(1130, 'en')).toBe('1,130');
        expect(formatKcal(1130.6, 'en')).toBe('1,131');
        expect(formatKcal(0, 'en')).toBe('0');
        expect(formatKcal(-250, 'en')).toBe('-250');
    });

    it('keeps two decimals of a quantity and one of grams', () => {
        expect(formatQuantity(0.25, 'en')).toBe('0.25');
        expect(formatQuantity(1, 'en')).toBe('1');
        expect(formatQuantity(1.005, 'en')).toBe('1.01');
        expect(formatGrams(28.46, 'en')).toBe('28.5');
        expect(formatGrams(140, 'en')).toBe('140');
    });

    it('uses the locale separators', () => {
        expect(formatKcal(1130, 'ms')).toBe('1,130');
        expect(formatGrams(28.5, 'de')).toBe('28,5');
    });
});

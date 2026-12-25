import { describe, expect, it } from 'vite-plus/test';
import {
    currentFragment,
    suggestFoods,
    usualMealNames,
    whenLabel,
    withoutFragment,
} from '@/lib/foodSuggest';
import type { HistoryFood, PastFood, SavedFood } from '@/types/nutrition';

const saved = (id: number, name: string): SavedFood => ({
    id,
    name,
    servingQuantity: 1,
    servingUnit: null,
    kcal: 100,
    proteinG: 1,
    carbsG: 1,
    fatG: 1,
    sugarG: null,
    addedSugarG: null,
    fibreG: null,
    sodiumMg: null,
});

const past = (name: string): PastFood => ({
    name,
    quantity: 1,
    unit: null,
    kcal: 100,
    proteinG: 1,
    carbsG: 1,
    fatG: 1,
    sugarG: null,
    addedSugarG: null,
    fibreG: null,
    sodiumMg: null,
});

const hist = (name: string, uses: number): HistoryFood => ({
    food: past(name),
    uses,
});

describe('currentFragment', () => {
    it.each([
        ['teh t', 'teh t'],
        ['nasi lemak and teh t', 'teh t'],
        ['nasi lemak dan teh', 'teh'],
        ['roti, teh', 'teh'],
        ['nasi lemak, ', ''],
        ['a\nteh', 'teh'],
        ['sandwich', 'sandwich'],
    ])('reads %j as %j', (text, fragment) => {
        expect(currentFragment(text)).toBe(fragment);
    });
});

describe('withoutFragment', () => {
    it.each([
        ['nasi lemak and teh t', 'nasi lemak'],
        ['roti + teh', 'roti'],
        ['teh t', ''],
    ])('turns %j into %j', (text, rest) => {
        expect(withoutFragment(text)).toBe(rest);
    });
});

describe('suggestFoods', () => {
    const mine = [saved(2, 'Teh tarik'), saved(1, 'Roti canai')];

    it('lists My foods alphabetically when the box is empty', () => {
        const result = suggestFoods('  ', mine, [hist('Teh o', 3)]);

        expect(result.map((s) => [s.kind, s.food.name])).toEqual([
            ['saved', 'Roti canai'],
            ['saved', 'Teh tarik'],
        ]);
    });

    it('needs two characters of the current fragment', () => {
        expect(suggestFoods('t', mine, [])).toEqual([]);
        expect(suggestFoods('nasi and t', mine, [])).toEqual([]);
        expect(suggestFoods('te', mine, [])).toHaveLength(1);
    });

    it('ranks My foods first, then history by uses', () => {
        const result = suggestFoods('nasi lemak and teh', mine, [
            hist('Teh o', 2),
            hist('Teh ais', 5),
            hist('Teh bunga', 5),
        ]);

        expect(result.map((s) => [s.kind, s.food.name])).toEqual([
            ['saved', 'Teh tarik'],
            ['past', 'Teh ais'],
            ['past', 'Teh bunga'],
            ['past', 'Teh o'],
        ]);
    });

    it('dedupes a history food that is also in My foods', () => {
        const result = suggestFoods('teh', mine, [hist(' teh TARIK ', 9)]);

        expect(result.map((s) => s.kind)).toEqual(['saved']);
    });

    it('stops at five', () => {
        const many = Array.from({ length: 8 }, (_, i) => hist(`Teh ${i}`, i));

        expect(suggestFoods('teh', [], many)).toHaveLength(5);
        expect(
            suggestFoods(
                '',
                Array.from({ length: 8 }, (_, i) => saved(i, `F${i}`)),
                [],
            ),
        ).toHaveLength(5);
    });
});

describe('usualMealNames', () => {
    it('joins a short pair', () => {
        expect(
            usualMealNames({
                foods: [past('Roti'), past('Teh')],
                kcal: 300,
                times: 3,
            }),
        ).toBe('Roti + Teh');
    });

    it('cuts a long list to 32 characters ending in an ellipsis', () => {
        const names = usualMealNames({
            foods: [past('Nasi lemak ayam'), past('Teh tarik'), past('Kuih')],
            kcal: 900,
            times: 2,
        });

        expect(names).toHaveLength(32);
        expect(names.endsWith('…')).toBe(true);
    });
});

describe('whenLabel', () => {
    it('says Today and Yesterday, else a short date', () => {
        expect(whenLabel('2026-12-22', '2026-12-22', 'en-MY')).toBe('Today');
        expect(whenLabel('2026-12-21', '2026-12-22', 'en-MY')).toBe(
            'Yesterday',
        );
        expect(whenLabel('2026-12-01', '2026-12-22', 'en-MY')).toBe('1 Dec');
    });

    it('knows yesterday across a month boundary', () => {
        expect(whenLabel('2026-11-30', '2026-12-01', 'en-MY')).toBe(
            'Yesterday',
        );
    });
});

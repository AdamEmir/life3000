import { describe, expect, it } from 'vite-plus/test';
import { withAlpha } from '@/lib/chartColors';
import { missingNutrientLabel, nutrientRows } from '@/lib/nutrition';

const limits = { addedSugarMaxG: 50, fibreMinG: 25, sodiumMaxMg: 2000 };
const row = (
    key: string,
    values: Partial<Record<'addedSugarG' | 'fibreG' | 'sodiumMg', number>>,
) =>
    nutrientRows(
        { addedSugarG: null, fibreG: null, sodiumMg: null, ...values },
        limits,
    ).find((r) => r.key === key)!;

describe('nutrientRows', () => {
    it('keeps added sugar at the limit under it, 0.1 over it is over', () => {
        expect(row('added-sugar', { addedSugarG: 50 })).toMatchObject({
            bad: false,
            status: 'Under the limit',
        });
        expect(row('added-sugar', { addedSugarG: 50.1 })).toMatchObject({
            bad: true,
            status: 'Over the limit',
        });
    });

    it('keeps sodium at 2000 under the limit and 2001 over it', () => {
        expect(row('sodium', { sodiumMg: 2000 })).toMatchObject({
            bad: false,
            status: 'Under the limit',
        });
        expect(row('sodium', { sodiumMg: 2001 })).toMatchObject({
            bad: true,
            status: 'Over the limit',
        });
    });

    it('meets the fibre goal at 25 and misses it at 24.9', () => {
        expect(row('fibre', { fibreG: 25 })).toMatchObject({
            bad: false,
            status: 'Goal met',
        });
        expect(row('fibre', { fibreG: 24.9 })).toMatchObject({
            bad: true,
            status: 'Below the goal',
        });
    });

    it('treats a null value as unknown, never 0', () => {
        for (const key of ['added-sugar', 'fibre', 'sodium']) {
            expect(row(key, {})).toMatchObject({
                value: null,
                bad: false,
                status: null,
                width: 0,
            });
        }
    });

    it('turns only a limit bar red and caps the bar width', () => {
        expect(row('sodium', { sodiumMg: 4000 })).toMatchObject({
            barBad: true,
            width: 100,
        });
        expect(row('fibre', { fibreG: 10 })).toMatchObject({
            bad: true,
            barBad: false,
            width: 40,
        });
    });
});

describe('withAlpha', () => {
    it('adds alpha to a 6-digit hex and leaves other colours alone', () => {
        expect(withAlpha('#ff0000', 0.2)).toBe('#ff000033');
        expect(withAlpha('rgb(1, 2, 3)', 0.2)).toBe('rgb(1, 2, 3)');
    });
});

describe('missingNutrientLabel', () => {
    it('says no food for a day without food, otherwise not known', () => {
        expect(missingNutrientLabel(0)).toBe('No food logged');
        expect(missingNutrientLabel(3)).toBe("Not known for this day's foods");
    });
});

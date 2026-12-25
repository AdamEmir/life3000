import { describe, expect, it } from 'vitest';
import { waterAfter } from '@/lib/water';
import type { WaterDay } from '@/types/water';

const day = (glasses: number): WaterDay => ({
    date: '2026-12-25',
    glasses,
    ml: glasses * 250,
    goal: { ml: 2750, glasses: 11, source: 'weight' },
});

describe('waterAfter', () => {
    it('adds and removes a glass', () => {
        expect(waterAfter(day(5), 1)).toMatchObject({ glasses: 6, ml: 1500 });
        expect(waterAfter(day(0), -1)).toMatchObject({ glasses: 0, ml: 0 });
        expect(waterAfter(day(40), 1).glasses).toBe(40);
    });

    it('keeps the date and goal', () => {
        expect(waterAfter(day(1), 1).goal.glasses).toBe(11);
    });
});

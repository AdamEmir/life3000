import { describe, expect, it } from 'vitest';
import { loggedAverage, MIN_CHART_DAYS } from '@/lib/foodTrends';

describe('loggedAverage', () => {
    it('averages logged days only and skips gaps', () => {
        expect(
            loggedAverage([
                { date: '2026-12-23', value: 2000 },
                { date: '2026-12-24', value: null },
                { date: '2026-12-25', value: 1000 },
            ]),
        ).toEqual({ average: 1500, days: 2 });
    });

    it('has no average without a logged day', () => {
        expect(loggedAverage([{ date: '2026-12-25', value: null }])).toEqual({
            average: null,
            days: 0,
        });
    });
});

it('needs four logged days for a chart', () => {
    expect(MIN_CHART_DAYS).toBe(4);
});

import type { TrendPoint } from '@/types/nutrition';

/** Fewer logged days than this show a stat line instead of a chart. */
export const MIN_CHART_DAYS = 4;

/** The mean of the logged days of a series (a null day is a gap, not 0) and how many days that is. */
export function loggedAverage(points: TrendPoint[]): {
    average: number | null;
    days: number;
} {
    const values = points.flatMap((p) => (p.value === null ? [] : [p.value]));

    return {
        average:
            values.length === 0
                ? null
                : values.reduce((sum, v) => sum + v, 0) / values.length,
        days: values.length,
    };
}

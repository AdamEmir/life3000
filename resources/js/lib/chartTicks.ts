/**
 * Thin out axis ticks so no two sit closer than `minGap` (in the ticks' own units). The first and last ticks
 * (the ends of the range) always stay; an inner tick goes when it is too close to the one kept before it or to
 * the last one. Chart.js steps ticks evenly from the start and then adds the end, so without this the tick
 * before the end can land a few days from it and the two date labels run into each other.
 */
export function spreadTicks(values: number[], minGap: number): number[] {
    if (values.length < 3) {
        return values;
    }

    const last = values[values.length - 1];
    const kept = [values[0]];

    for (const value of values.slice(1, -1)) {
        if (value - kept[kept.length - 1] >= minGap && last - value >= minGap) {
            kept.push(value);
        }
    }

    kept.push(last);

    return kept;
}

const MS_PER_DAY = 86_400_000;

/** A `Y-m-d` date as a whole day number (days since 1970-01-01 UTC), the x value of a date axis. */
export function dayNumber(ymd: string): number {
    const [year, month, day] = ymd.split('-').map(Number);

    return Date.UTC(year, month - 1, day) / MS_PER_DAY;
}

/** The `Y-m-d` date of a day number from `dayNumber`. */
export function dateFromDay(day: number): string {
    return new Date(day * MS_PER_DAY).toISOString().slice(0, 10);
}

/** The first day the Food page accepts (FoodDayController refuses earlier dates). */
export const FIRST_DAY = '2000-01-01';

/** One day of the week strip, Y-m-d. */
export type StripDay = {
    date: string;
    /** The day the page shows. */
    selected: boolean;
    today: boolean;
    /** From FIRST_DAY to today: later and earlier days are shown but cannot be opened. */
    openable: boolean;
    /** The day has at least one meal. */
    logged: boolean;
};

export type WeekStrip = {
    /** Monday to Sunday of the shown day's week. */
    days: StripDay[];
    /** A week before the shown day (not before FIRST_DAY), or null when its week already holds FIRST_DAY. */
    previousWeek: string | null;
    /** A week after the shown day (not after today), or null when its week holds today. */
    nextWeek: string | null;
};

/** A Y-m-d date moved by whole days, computed in UTC so no time zone or daylight shift can skip a day. */
export function addDays(ymd: string, days: number): string {
    const [year, month, day] = ymd.split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1, day + days));

    return date.toISOString().slice(0, 10);
}

/** Monday of the Y-m-d date's week. */
function mondayOf(ymd: string): string {
    const [year, month, day] = ymd.split('-').map(Number);
    const weekday = new Date(Date.UTC(year, month - 1, day)).getUTCDay(); // 0 = Sunday

    return addDays(ymd, -((weekday + 6) % 7));
}

/**
 * The week strip for a shown day: its Monday-to-Sunday week, and the days a week back and forward. Y-m-d strings
 * compare in date order, so plain string comparison is used throughout.
 */
export function weekStrip(
    date: string,
    today: string,
    loggedDates: readonly string[] = [],
): WeekStrip {
    const monday = mondayOf(date);
    const days = Array.from({ length: 7 }, (_, i) => {
        const day = addDays(monday, i);

        return {
            date: day,
            selected: day === date,
            today: day === today,
            openable: day >= FIRST_DAY && day <= today,
            logged: loggedDates.includes(day),
        };
    });
    const sunday = days[6].date;
    const back = addDays(date, -7);
    const forward = addDays(date, 7);

    return {
        days,
        previousWeek:
            monday <= FIRST_DAY ? null : back < FIRST_DAY ? FIRST_DAY : back,
        nextWeek: sunday >= today ? null : forward > today ? today : forward,
    };
}

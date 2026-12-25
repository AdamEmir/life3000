/** The 96 quarter hours of a day, valued HH:MM and labelled in the user's language ("7:30 PM", "19:30"). */
export function quarterHours(
    locale: string,
): { value: string; label: string }[] {
    const format = new Intl.DateTimeFormat(locale, {
        hour: 'numeric',
        minute: '2-digit',
    });

    return Array.from({ length: 96 }, (_, i) => {
        const hour = Math.floor(i / 4);
        const minute = (i % 4) * 15;

        return {
            value: `${String(hour).padStart(2, '0')}:${String(minute).padStart(2, '0')}`,
            label: format.format(new Date(2000, 0, 1, hour, minute)),
        };
    });
}

function toMinutes(time: string): number {
    const [hours, minutes] = time.split(':').map(Number);

    return hours * 60 + minutes;
}

/**
 * Whether a minute of the day (0-1439) is in quiet hours: start inclusive, end exclusive, across midnight when the end
 * is earlier than the start. Both null means quiet hours are off.
 */
export function isQuietMinute(
    minute: number,
    from: string | null,
    until: string | null,
): boolean {
    if (from === null || until === null) {
        return false;
    }

    const start = toMinutes(from);
    const end = toMinutes(until);

    return start < end
        ? minute >= start && minute < end
        : minute >= start || minute < end;
}

/**
 * Whether a nudge at `time` can never be sent: every minute of its window [time, min(time + window, 1440)) is quiet.
 */
export function nudgeSilenced(
    time: string,
    from: string | null,
    until: string | null,
    windowMinutes: number,
): boolean {
    if (from === null || until === null) {
        return false;
    }

    const start = toMinutes(time);
    const end = Math.min(start + windowMinutes, 1440);

    for (let minute = start; minute < end; minute++) {
        if (!isQuietMinute(minute, from, until)) {
            return false;
        }
    }

    return end > start;
}

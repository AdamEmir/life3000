import type { LatestWeight, Paginated, WeightEntry } from '@/types/weight';

/** The weight page props an optimistic save touches. */
export type WeightPageProps = {
    entries: Paginated<WeightEntry>;
    latest: LatestWeight | null;
    today: string;
};

/** A posted form value as text ('' for anything that is not a string or number). */
export function formText(value: unknown): string {
    if (typeof value === 'string') {
        return value.trim();
    }

    return typeof value === 'number' ? String(value) : '';
}

/** Parse a decimal typed with a dot or a comma ("72,5"); null when empty or not a plain number. */
export function parseDecimal(value: unknown): number | null {
    const text = formText(value).replace(',', '.');

    return /^\d+(\.\d+)?$/.test(text) ? Number(text) : null;
}

/**
 * The page props after a weight save, applied before the server answers (Inertia's optimistic update; rolled back
 * automatically when the save fails).
 *
 * Mirrors WeightEntryController: a new entry replaces the row of the same day or is added in date order, an edit
 * replaces its row, and on page 1 the newest row is the latest weight. Returns undefined (no optimistic change) for
 * input the server will refuse anyway: weight outside 20-400 kg, body fat outside 2-75 %, a future or missing
 * date, or an edit onto a date another row already has.
 */
export function optimisticWeightProps(
    page: WeightPageProps,
    data: Record<string, unknown>,
    entryId: number | null,
): Partial<WeightPageProps> | undefined {
    const weightKg = parseDecimal(data.weight_kg);
    const measuredOn = formText(data.measured_on);
    const fatText = formText(data.body_fat_pct);
    const bodyFatPct = fatText === '' ? null : parseDecimal(fatText);
    const note = formText(data.note) || null;

    if (
        weightKg === null ||
        weightKg < 20 ||
        weightKg > 400 ||
        (fatText !== '' &&
            (bodyFatPct === null || bodyFatPct < 2 || bodyFatPct > 75)) ||
        !/^\d{4}-\d{2}-\d{2}$/.test(measuredOn) ||
        measuredOn > page.today
    ) {
        return undefined;
    }

    const values = { measuredOn, weightKg, bodyFatPct, note };
    const rows = page.entries.data.map((row) => ({ ...row }));

    if (entryId === null) {
        const sameDay = rows.find((row) => row.measuredOn === measuredOn);

        if (sameDay) {
            Object.assign(sameDay, values);
        } else if (belongsOnPage(page.entries, measuredOn)) {
            // A temporary id; the server's answer replaces the row.
            rows.push({ id: -Date.now(), ...values });
        }
    } else {
        const row = rows.find((candidate) => candidate.id === entryId);

        if (
            !row ||
            rows.some(
                (other) =>
                    other.id !== entryId && other.measuredOn === measuredOn,
            )
        ) {
            return undefined;
        }

        Object.assign(row, values);
    }

    rows.sort((a, b) => b.measuredOn.localeCompare(a.measuredOn));

    let latest = page.latest;

    if (page.entries.current_page === 1 && rows.length > 0) {
        latest = { date: rows[0].measuredOn, weightKg: rows[0].weightKg };
    } else if (latest === null || measuredOn >= latest.date) {
        latest = { date: measuredOn, weightKg };
    }

    return { entries: { ...page.entries, data: rows }, latest };
}

/**
 * Whether a new date lands on this page (rows are newest first): not above its newest row unless this is page 1,
 * and not below its oldest row unless there is no next page (else it belongs on a later page and would vanish).
 */
function belongsOnPage(
    entries: Paginated<WeightEntry>,
    measuredOn: string,
): boolean {
    const rows = entries.data;

    if (rows.length === 0) {
        return entries.current_page === 1;
    }

    const newest = rows[0].measuredOn;
    const oldest = rows[rows.length - 1].measuredOn;

    return (
        (entries.current_page === 1 || measuredOn <= newest) &&
        (entries.next_page_url === null || measuredOn >= oldest)
    );
}

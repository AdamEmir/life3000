import type {
    HistoryFood,
    SavedFood,
    Suggestion,
    UsualMeal,
} from '@/types/nutrition';

/** What separates one food from the next in the describe box: , + a newline, or the words "and" / "dan". */
const SEPARATOR = /,|\+|\n|\s+(?:and|dan)\s+/giu;

/** Where the last separator of `text` starts and ends, or null when there is none. */
function lastSeparator(text: string): { start: number; end: number } | null {
    let last: { start: number; end: number } | null = null;

    for (const match of text.matchAll(SEPARATOR)) {
        last = { start: match.index, end: match.index + match[0].length };
    }

    return last;
}

/** The food being typed: the text after the last separator, start-trimmed. */
export function currentFragment(text: string): string {
    const separator = lastSeparator(text);

    return (separator ? text.slice(separator.end) : text).trimStart();
}

/** The text without the food being typed and the separator before it, end-trimmed. */
export function withoutFragment(text: string): string {
    const separator = lastSeparator(text);

    return (separator ? text.slice(0, separator.start) : '').trimEnd();
}

/**
 * Foods to offer while typing: with an empty box, My foods A to Z; otherwise those whose name contains the current
 * fragment (at least 2 characters), My foods first and then history by uses. A history food named like a My food is
 * dropped.
 */
export function suggestFoods(
    text: string,
    saved: SavedFood[],
    history: HistoryFood[],
    limit = 5,
): Suggestion[] {
    const byName = (a: string, b: string) => a.localeCompare(b);
    const mine = [...saved].sort((a, b) => byName(a.name, b.name));

    if (text.trim() === '') {
        return mine
            .slice(0, limit)
            .map((food) => ({ kind: 'saved', food }) as const);
    }

    const fragment = currentFragment(text).toLowerCase();

    if (fragment.length < 2) {
        return [];
    }

    const matches = (name: string) => name.toLowerCase().includes(fragment);
    const owned = new Set(mine.map((food) => food.name.trim().toLowerCase()));

    const fromMine = mine
        .filter((food) => matches(food.name))
        .map((food) => ({ kind: 'saved', food }) as const);
    const fromHistory = history
        .filter(
            (entry) =>
                matches(entry.food.name) &&
                !owned.has(entry.food.name.trim().toLowerCase()),
        )
        .sort((a, b) => b.uses - a.uses || byName(a.food.name, b.food.name))
        .map((entry) => ({ kind: 'past', food: entry.food }) as const);

    return [...fromMine, ...fromHistory].slice(0, limit);
}

/** A usual meal's food names joined with " + ", cut to `max` characters with an ellipsis. */
export function usualMealNames(meal: UsualMeal, max = 32): string {
    const names = meal.foods.map((food) => food.name).join(' + ');

    return names.length > max ? `${names.slice(0, max - 1)}…` : names;
}

/**
 * When a meal was eaten: the English keys "Today" / "Yesterday" (translate them where shown) or a short date in
 * `locale`. Dates are Y-m-d and formatted at UTC noon so the day never shifts.
 */
export function whenLabel(date: string, today: string, locale: string): string {
    const atNoon = (ymd: string) => new Date(`${ymd}T12:00:00Z`);

    if (date === today) {
        return 'Today';
    }

    const yesterday = new Date(atNoon(today).getTime() - 86_400_000);

    if (date === yesterday.toISOString().slice(0, 10)) {
        return 'Yesterday';
    }

    return new Intl.DateTimeFormat(locale, {
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    }).format(atNoon(date));
}

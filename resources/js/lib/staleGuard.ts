/**
 * A generation counter for async work that can be overtaken: take a ticket when the work starts, and ignore its
 * result unless the ticket is still current. `invalidate()` (e.g. when a sheet closes) makes every ticket stale.
 */
export function createStaleGuard() {
    let generation = 0;

    return {
        /** Start new work; any earlier ticket becomes stale. */
        next(): number {
            generation += 1;

            return generation;
        },
        /** Make every ticket taken so far stale. */
        invalidate(): void {
            generation += 1;
        },
        /** Whether the ticket is still the newest. */
        isCurrent(ticket: number): boolean {
            return ticket === generation;
        },
    };
}

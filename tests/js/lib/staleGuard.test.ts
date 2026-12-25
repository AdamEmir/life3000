import { describe, expect, it } from 'vitest';
import { createStaleGuard } from '@/lib/staleGuard';

describe('createStaleGuard', () => {
    it('keeps the newest ticket current and stales older ones', () => {
        const guard = createStaleGuard();
        const first = guard.next();
        const second = guard.next();

        expect(guard.isCurrent(first)).toBe(false);
        expect(guard.isCurrent(second)).toBe(true);
    });

    it('stales every ticket after invalidate', () => {
        const guard = createStaleGuard();
        const ticket = guard.next();

        guard.invalidate();

        expect(guard.isCurrent(ticket)).toBe(false);
    });
});

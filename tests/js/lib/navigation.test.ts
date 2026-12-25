import { describe, expect, it } from 'vitest';
import { isSectionActive } from '@/lib/navigation';

describe('isSectionActive', () => {
    it('is active on the section and its sub pages', () => {
        expect(isSectionActive('/weight', '/weight')).toBe(true);
        expect(isSectionActive('/weight/measurements', '/weight')).toBe(true);
        expect(isSectionActive('/weight/photos', '/weight')).toBe(true);
        expect(isSectionActive('/food/trends', '/food')).toBe(true);
    });

    it('is not active elsewhere, and respects the segment boundary', () => {
        expect(isSectionActive('/dashboard', '/weight')).toBe(false);
        expect(isSectionActive('/weightless', '/weight')).toBe(false);
    });

    it('ignores query strings and uses the first segment of the href', () => {
        expect(isSectionActive('/weight?range=1y', '/weight?x=1')).toBe(true);
        expect(isSectionActive('/settings/password', '/settings/profile')).toBe(
            true,
        );
    });
});

import { describe, expect, it } from 'vite-plus/test';
import { renewalDate } from '@/lib/vehicles';

describe('renewalDate', () => {
    it('is the same day next year', () => {
        expect(renewalDate('2027-03-14')).toBe('2028-03-14');
        expect(renewalDate('2026-12-31')).toBe('2027-12-31');
    });

    it('moves 29 Feb to 28 Feb', () => {
        expect(renewalDate('2028-02-29')).toBe('2029-02-28');
    });
});

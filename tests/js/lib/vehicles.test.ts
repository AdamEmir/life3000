import { describe, expect, it } from 'vite-plus/test';
import type { RoadTax } from '@/types/vehicles';
import { renewalDate, roadTaxText } from '@/lib/vehicles';

describe('renewalDate', () => {
    it('is the same day next year', () => {
        expect(renewalDate('2027-03-14')).toBe('2028-03-14');
        expect(renewalDate('2026-12-31')).toBe('2027-12-31');
    });

    it('moves 29 Feb to 28 Feb', () => {
        expect(renewalDate('2028-02-29')).toBe('2029-02-28');
    });
});

describe('roadTaxText', () => {
    it('says nothing when no date is set', () => {
        const roadTax: RoadTax = {
            expiresOn: null,
            status: 'not_set',
            daysLeft: null,
        };

        expect(roadTaxText(roadTax)).toBe('');
    });

    it('says valid for a date far ahead', () => {
        const roadTax: RoadTax = {
            expiresOn: '2027-12-01',
            status: 'valid',
            daysLeft: 340,
        };

        expect(roadTaxText(roadTax)).not.toBe('');
    });
});

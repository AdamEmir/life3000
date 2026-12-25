import { describe, expect, it } from 'vitest';
import { formatCm } from '@/lib/format';
import { cmChange, PRIMARY_SITES, SITES } from '@/lib/measurements';

describe('formatCm', () => {
    it('always shows one decimal', () => {
        expect(formatCm(84.5, 'en')).toBe('84.5');
        expect(formatCm(84, 'en')).toBe('84.0');
        expect(formatCm('84.50', 'en')).toBe('84.5');
    });
});

describe('cmChange', () => {
    it('signs the change', () => {
        expect(cmChange(-3.5, 'en')).toBe('-3.5 cm');
        expect(cmChange(1, 'en')).toBe('+1.0 cm');
        expect(cmChange(0, 'en')).toBe('0.0 cm');
        expect(cmChange(null, 'en')).toBe('–');
    });
});

describe('sites', () => {
    it('lists the sites in table order', () => {
        expect(SITES).toEqual([
            'waist',
            'hip',
            'chest',
            'arm',
            'neck',
            'thigh',
        ]);
        expect(PRIMARY_SITES).toEqual(['waist', 'hip', 'chest', 'arm']);
    });
});

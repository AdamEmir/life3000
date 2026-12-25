import { describe, expect, it } from 'vite-plus/test';
import { badgeText, isSitePath } from '@/lib/inbox';

describe('badgeText', () => {
    it('is empty at zero', () => {
        expect(badgeText(0)).toBe('');
    });

    it('shows the number up to 9', () => {
        expect(badgeText(3)).toBe('3');
        expect(badgeText(9)).toBe('9');
    });

    it('caps above 9', () => {
        expect(badgeText(10)).toBe('9+');
        expect(badgeText(120)).toBe('9+');
    });
});

describe('isSitePath', () => {
    it('accepts same-site paths only', () => {
        expect(isSitePath('/vehicles/1')).toBe(true);
        expect(isSitePath('https://evil.example')).toBe(false);
        expect(isSitePath('//evil.example')).toBe(false);
        expect(isSitePath('/\\evil.example')).toBe(false);
        expect(isSitePath(null)).toBe(false);
        expect(isSitePath('/\t/evil.example')).toBe(false);
        expect(isSitePath('/\n/evil.example')).toBe(false);
        expect(isSitePath(' /x')).toBe(false);
    });
});

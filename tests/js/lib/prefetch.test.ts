import { describe, expect, it } from 'vite-plus/test';
import { shouldFlushPrefetch } from '@/lib/prefetch';

describe('shouldFlushPrefetch', () => {
    it('flushes after the inbox page, which marks everything read', () => {
        expect(shouldFlushPrefetch('inbox/Index')).toBe(true);
    });

    it('leaves other pages alone', () => {
        expect(shouldFlushPrefetch('Dashboard')).toBe(false);
    });
});

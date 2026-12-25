import { describe, expect, it } from 'vite-plus/test';
import { shouldFlushPrefetch, shouldRefreshInbox } from '@/lib/prefetch';

describe('shouldFlushPrefetch', () => {
    it('flushes after the inbox page, which marks everything read', () => {
        expect(shouldFlushPrefetch('inbox/Index')).toBe(true);
    });

    it('leaves other pages alone', () => {
        expect(shouldFlushPrefetch('Dashboard')).toBe(false);
    });
});

describe('shouldRefreshInbox', () => {
    it('refreshes the unread count when a page comes back from history', () => {
        expect(shouldRefreshInbox('Dashboard', 'history')).toBe(true);
    });

    it('leaves fresh visits alone, they already carry the count', () => {
        expect(shouldRefreshInbox('Dashboard', 'visit')).toBe(false);
        expect(shouldRefreshInbox('Dashboard', 'initial')).toBe(false);
    });

    it('leaves the inbox page itself alone', () => {
        expect(shouldRefreshInbox('inbox/Index', 'history')).toBe(false);
    });
});

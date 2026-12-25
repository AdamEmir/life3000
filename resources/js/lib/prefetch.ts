import { router } from '@inertiajs/vue3';
import { mainNavItems } from '@/lib/navigation';
import { toUrl } from '@/lib/utils';

/** Fresh for 30 s, then served stale (and refetched in the background) for up to 5 min. */
export const NAV_CACHE_FOR = ['30s', '5m'];

/**
 * Prefetch the main tabs (Doherty threshold: a tap shows a cached page). Phones have no hover, so the bottom bar
 * calls this on mount, after every navigation and after a save flushes the cache. Inertia skips the current page,
 * a request already in flight and a copy that is still fresh.
 */
export function prefetchMainNav(): void {
    for (const item of mainNavItems()) {
        router.prefetch(toUrl(item.href), {}, { cacheFor: NAV_CACHE_FOR });
    }
}

/**
 * Whether landing on this page makes the prefetched copies of other pages stale. Opening the inbox marks everything
 * read, so a cached page would bring the cleared unread badge back.
 */
export function shouldFlushPrefetch(component: string): boolean {
    return component === 'inbox/Index';
}

/**
 * Whether a page just restored from browser history needs a fresh unread count. Inertia redraws a history page from
 * its saved copy without asking the server, so after the inbox cleared the badge, Back would bring it back. Fresh
 * visits already carry the count, and the inbox page clears it itself.
 */
export function shouldRefreshInbox(
    component: string,
    type: 'initial' | 'visit' | 'history',
): boolean {
    return type === 'history' && component !== 'inbox/Index';
}

<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, useTemplateRef } from 'vue';
import CrossfadeIcon from '@/components/motion/CrossfadeIcon.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useViewTransition } from '@/composables/useViewTransition';
import { mainNavItems } from '@/lib/navigation';
import { NAV_CACHE_FOR, prefetchMainNav } from '@/lib/prefetch';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

const items = mainNavItems();
const { currentUrl } = useCurrentUrl();
const viewTransition = useViewTransition();

// The bar grows with the text size, so publish its real height: page content
// pads by it and toasts sit above it (--bottom-nav-height, see the layouts).
const nav = useTemplateRef<HTMLElement>('nav');
let observer: ResizeObserver | null = null;

// Prefetch the tabs on phones only (the bar is hidden from md up, where the sidebar prefetches on hover). Deferred
// a tick so it runs after app.ts has flushed the cache following a save.
const stopListening: VoidFunction[] = [];

function prefetchTabs() {
    window.setTimeout(() => {
        // getClientRects() is empty while the bar is display:none (md and up).
        if (nav.value && nav.value.getClientRects().length > 0) {
            prefetchMainNav();
        }
    }, 0);
}

onMounted(() => {
    prefetchTabs();
    stopListening.push(
        router.on('navigate', prefetchTabs),
        router.on('finish', (event) => {
            if (event.detail.visit.method !== 'get') {
                prefetchTabs();
            }
        }),
    );

    if (!nav.value) {
        return;
    }

    observer = new ResizeObserver(() => {
        document.documentElement.style.setProperty(
            '--bottom-nav-height',
            `${nav.value?.offsetHeight ?? 0}px`,
        );
    });
    observer.observe(nav.value);
});

onBeforeUnmount(() => {
    stopListening.forEach((stop) => stop());
    observer?.disconnect();
    document.documentElement.style.removeProperty('--bottom-nav-height');
});

// A tab stays active on the section's sub pages (e.g. /settings/password).
function isActive(item: NavItem): boolean {
    const path = new URL(toUrl(item.href), 'http://localhost').pathname;
    const section = '/' + path.split('/').filter(Boolean)[0];

    return (
        currentUrl.value === section ||
        currentUrl.value.startsWith(section + '/')
    );
}
</script>

<template>
    <nav
        ref="nav"
        :aria-label="$t('Main navigation')"
        class="fixed inset-x-0 bottom-0 z-40 border-t bg-chrome pb-[env(safe-area-inset-bottom)] [view-transition-name:bottom-nav] md:hidden"
    >
        <ul class="flex">
            <li v-for="item in items" :key="item.title" class="flex-1">
                <!-- Prefetched by prefetchTabs() (phones have no hover); hover covers a mouse on a narrow window. -->
                <Link
                    :href="item.href"
                    prefetch
                    :cache-for="NAV_CACHE_FOR"
                    :view-transition="viewTransition.enabled.value"
                    :aria-current="isActive(item) ? 'page' : undefined"
                    class="relative flex min-h-14 min-w-11 flex-col items-center justify-center gap-1 px-1 py-1.5 text-xs font-medium text-muted-foreground outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset aria-[current=page]:text-foreground"
                >
                    <!-- Decorative mauve bar above the active tab's icon; aria-current, the bolder icon and the darker
                         label carry the state, so colour is not the only cue. -->
                    <span
                        v-if="isActive(item)"
                        aria-hidden="true"
                        class="absolute top-1 left-1/2 h-[3px] w-8 -translate-x-1/2 rounded-full bg-tab-indicator"
                        data-tab-indicator
                    />
                    <!-- The active tab's icon cross-fades to a bolder, tinted ("filled") look. -->
                    <CrossfadeIcon
                        v-if="item.icon"
                        :icon="item.icon"
                        :state="isActive(item) ? 'active' : 'idle'"
                        :icon-class="
                            isActive(item)
                                ? 'size-5 fill-current/15 stroke-[2.5]'
                                : 'size-5'
                        "
                    />
                    <!-- Five tabs at 390 px leave ~76 px per label: the longest (BM "Berat badan") fits on one line; a
                         larger text size wraps it onto two lines rather than truncating it. -->
                    <span class="text-center leading-tight">{{
                        $t(item.title)
                    }}</span>
                </Link>
            </li>
        </ul>
    </nav>
</template>

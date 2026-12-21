<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { mainNavItems } from '@/lib/navigation';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

const items = mainNavItems();
const { currentUrl } = useCurrentUrl();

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
        :aria-label="$t('Main navigation')"
        class="fixed inset-x-0 bottom-0 z-40 border-t bg-background pb-[env(safe-area-inset-bottom)] md:hidden"
    >
        <ul class="flex">
            <li v-for="item in items" :key="item.title" class="flex-1">
                <Link
                    :href="item.href"
                    :aria-current="isActive(item) ? 'page' : undefined"
                    class="flex min-h-14 min-w-11 flex-col items-center justify-center gap-1 px-2 py-1.5 text-xs font-medium text-muted-foreground outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset aria-[current=page]:text-foreground"
                >
                    <component
                        :is="item.icon"
                        class="size-5"
                        aria-hidden="true"
                    />
                    <span>{{ $t(item.title) }}</span>
                </Link>
            </li>
        </ul>
    </nav>
</template>

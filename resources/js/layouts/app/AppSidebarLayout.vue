<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import BottomNav from '@/components/BottomNav.vue';
import { Toaster } from '@/components/ui/sonner';
import { useMediaQuery } from '@/composables/useMediaQuery';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

// The bottom bar shows below Tailwind's md breakpoint (768px), but vue-sonner's own mobile offset only applies
// at 600px and below. Apply the bar-clearing offset to both while the bar is visible; desktop keeps the default.
const desktop = useMediaQuery('(min-width: 768px)');
const aboveBottomNav = {
    bottom: 'calc(var(--bottom-nav-height, 3.5rem) + 0.75rem)',
};
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent
            variant="sidebar"
            class="min-w-0 overflow-x-clip pb-[var(--bottom-nav-height,calc(3.5rem+env(safe-area-inset-bottom)))] md:pb-0"
        >
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <slot />
        </AppContent>
        <BottomNav />
        <Toaster
            :offset="desktop ? undefined : aboveBottomNav"
            :mobile-offset="aboveBottomNav"
        />
    </AppShell>
</template>

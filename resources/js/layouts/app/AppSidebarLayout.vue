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

// Below Tailwind's md breakpoint (768px) the bottom bar and the pages' primary buttons (form Save, thumb-zone
// actions) sit at the bottom, so toasts show at the top there and never cover them; vue-sonner's own mobile
// offset only applies at 600px and below, so the top offset is set for both. Desktop keeps bottom-right.
const desktop = useMediaQuery('(min-width: 768px)');
const belowTop = {
    top: 'calc(env(safe-area-inset-top) + 0.75rem)',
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
            :position="desktop ? 'bottom-right' : 'top-center'"
            :offset="desktop ? undefined : belowTop"
            :mobile-offset="belowTop"
        />
    </AppShell>
</template>

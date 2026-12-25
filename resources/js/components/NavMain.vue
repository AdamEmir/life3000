<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { isSectionActive } from '@/lib/navigation';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useViewTransition } from '@/composables/useViewTransition';
import type { NavItem } from '@/types';

defineProps<{
    items: NavItem[];
}>();

const { currentUrl } = useCurrentUrl();
const viewTransition = useViewTransition();
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel>{{ $t('Platform') }}</SidebarGroupLabel>
        <SidebarMenu>
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :is-active="isSectionActive(currentUrl, item.href)"
                    :tooltip="$t(item.title)"
                >
                    <Link
                        :href="item.href"
                        prefetch
                        :view-transition="viewTransition.enabled.value"
                    >
                        <component :is="item.icon" />
                        <span>{{ $t(item.title) }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>

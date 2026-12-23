<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { index as aiUsage } from '@/routes/admin/ai';
import { edit as aiSettings } from '@/routes/admin/ai/settings';
import { index as users } from '@/routes/admin/users';
import type { NavItem } from '@/types';

// Titles are translation keys. Hrefs are plain strings until the pages get Wayfinder actions (AI usage, AI settings and Users have one).
const sidebarNavItems: NavItem[] = [
    { title: 'AI usage', href: aiUsage() },
    { title: 'AI settings', href: aiSettings() },
    { title: 'Users', href: users() },
    { title: 'App health', href: '/admin/health' },
];

const { isCurrentUrl } = useCurrentUrl();
</script>

<template>
    <div class="px-4 py-6">
        <Heading
            :title="$t('Admin area')"
            :description="$t('Owner-only tools for running the app')"
        />

        <div class="flex flex-col lg:flex-row lg:space-x-12">
            <aside class="w-full max-w-xl lg:w-48">
                <nav
                    class="flex flex-col space-y-1 space-x-0"
                    :aria-label="$t('Admin')"
                >
                    <Button
                        v-for="item in sidebarNavItems"
                        :key="item.href as string"
                        variant="ghost"
                        :class="[
                            'w-full justify-start',
                            { 'bg-muted': isCurrentUrl(item.href) },
                        ]"
                        as-child
                    >
                        <Link
                            :href="item.href"
                            :aria-current="
                                isCurrentUrl(item.href) ? 'page' : undefined
                            "
                        >
                            {{ $t(item.title) }}
                        </Link>
                    </Button>
                </nav>
            </aside>

            <Separator class="my-6 lg:hidden" />

            <div class="flex-1">
                <section class="space-y-12">
                    <slot />
                </section>
            </div>
        </div>
    </div>
</template>

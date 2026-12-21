<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { dashboard } from '@/routes';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Today',
                href: dashboard(),
            },
        ],
    },
});
</script>

<template>
    <Head :title="$t('Today')" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <h1 class="text-2xl font-semibold">{{ $t('Today') }}</h1>

        <section
            class="rounded-xl border border-sidebar-border/70 p-6 text-center dark:border-sidebar-border"
        >
            <p class="text-muted-foreground">
                {{ $t('Start by logging your weight') }}
            </p>
        </section>
    </div>
</template>

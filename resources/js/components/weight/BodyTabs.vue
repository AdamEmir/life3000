<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { index as weightIndex } from '@/actions/App/Modules/Weight/Http/Controllers/WeightEntryController';
import { index as measurementsIndex } from '@/actions/App/Modules/Weight/Http/Controllers/BodyMeasurementController';
import { index as photosIndex } from '@/actions/App/Modules/Weight/Http/Controllers/ProgressPhotoController';
import { useCurrentUrl } from '@/composables/useCurrentUrl';

/**
 * The three Body sections as links (not ARIA tabs): each is its own page. The current one carries
 * aria-current="page". Photos is never prefetched: nothing of that page is fetched before it is opened.
 */
const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

const tabs = [
    {
        label: 'Weight',
        href: weightIndex(),
        prefetch: true,
        current: () => isCurrentUrl(weightIndex()),
    },
    {
        label: 'Measurements',
        href: measurementsIndex(),
        prefetch: true,
        current: () => isCurrentOrParentUrl(measurementsIndex()),
    },
    {
        label: 'Photos',
        href: photosIndex(),
        prefetch: false,
        current: () => isCurrentOrParentUrl(photosIndex()),
    },
];
</script>

<template>
    <nav
        :aria-label="$t('Body sections')"
        class="flex w-fit max-w-full rounded-lg border p-0.5"
    >
        <Link
            v-for="tab in tabs"
            :key="tab.label"
            :href="tab.href"
            :prefetch="tab.prefetch"
            :aria-current="tab.current() ? 'page' : undefined"
            class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md px-3 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background aria-[current=page]:bg-primary aria-[current=page]:text-primary-foreground dark:aria-[current=page]:ring-1 dark:aria-[current=page]:ring-ring dark:aria-[current=page]:ring-inset"
        >
            {{ $t(tab.label) }}
        </Link>
    </nav>
</template>

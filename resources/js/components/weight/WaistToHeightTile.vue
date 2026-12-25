<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowDown,
    CircleAlert,
    CircleCheck,
    TriangleAlert,
} from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { edit as editBody } from '@/routes/profile/body';
import { splitAroundLink } from '@/lib/sentenceParts';
import { bandLabel } from '@/lib/measurements';
import type { WaistHeightBand, WaistToHeight } from '@/types/weight';

/**
 * The waist-to-height ratio from the latest waist: a screening marker, not a diagnosis. The band is text plus an
 * icon, never colour alone.
 */
const props = defineProps<{
    ratio: WaistToHeight | null;
    hasHeight: boolean;
}>();

const page = usePage();
const locale = computed(() => page.props.locale as string);

const icons: Record<WaistHeightBand, typeof CircleCheck> = {
    low: ArrowDown,
    healthy: CircleCheck,
    increased: CircleAlert,
    high: TriangleAlert,
};

// One translatable sentence with the link in the middle: split it around a marker.
const heightParts = computed(() =>
    splitAroundLink(
        trans('Add your height in :link to see your waist-to-height ratio.', {
            link: '\u0000',
        }),
    ),
);

const shown = computed(() =>
    props.ratio
        ? new Intl.NumberFormat(locale.value, {
              minimumFractionDigits: 2,
              maximumFractionDigits: 2,
          }).format(props.ratio.ratio)
        : null,
);
</script>

<template>
    <section
        aria-labelledby="ratio-title"
        class="rounded-2xl border bg-card p-4"
        data-ratio-tile
    >
        <h2 id="ratio-title" class="text-sm text-muted-foreground">
            {{ $t('Waist-to-height ratio') }}
        </h2>

        <p v-if="!hasHeight" class="mt-1 text-sm">
            {{ heightParts[0] }}
            <Link
                :href="editBody()"
                class="inline-flex min-h-11 items-center font-medium underline underline-offset-2 outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
            >
                {{ $t('Body & targets') }}
            </Link>
            {{ heightParts[1] }}
        </p>
        <p v-else-if="!ratio" class="mt-1 text-sm">
            {{ $t('Log your waist to see your waist-to-height ratio.') }}
        </p>
        <template v-else>
            <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1">
                <span class="text-2xl font-semibold">{{ shown }}</span>
                <span class="inline-flex items-center gap-1.5 font-medium">
                    <component
                        :is="icons[ratio.band]"
                        class="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {{ $t(bandLabel(ratio.band)) }}
                </span>
            </p>
            <p class="mt-2 text-sm text-muted-foreground">
                {{
                    $t(
                        'A screening marker, not a diagnosis. Aim to keep your waist under half your height.',
                    )
                }}
            </p>
        </template>
    </section>
</template>

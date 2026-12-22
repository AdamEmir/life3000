<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import { index } from '@/actions/App/Modules/Nutrition/Http/Controllers/FoodDayController';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';

/**
 * Previous day / the shown day ("Today" or its date) / next day. Next is disabled on today, previous on the
 * first day the app accepts.
 */
const props = defineProps<{
    /** The shown day, Y-m-d. */
    date: string;
    today: string;
    previousDate: string;
    /** Null on today. */
    nextDate: string | null;
}>();

const FIRST_DAY = '2000-01-01';

const page = usePage();
const locale = computed(() => page.props.locale as string);

// Today has no date in its URL, as the meal saves redirect to it.
const dayHref = (ymd: string) =>
    ymd === props.today ? index() : index({ query: { date: ymd } });

const label = computed(() =>
    props.date === props.today
        ? null
        : formatDate(props.date, locale.value, {
              weekday: 'short',
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          }),
);
</script>

<template>
    <nav
        :aria-label="$t('Day')"
        class="flex items-center justify-between gap-2"
    >
        <Button
            v-if="date > FIRST_DAY"
            as-child
            variant="outline"
            size="icon"
            class="size-11"
        >
            <Link
                :href="dayHref(previousDate)"
                prefetch
                preserve-scroll
                :aria-label="$t('Previous day')"
                data-day-nav="previous"
            >
                <ChevronLeft />
            </Link>
        </Button>
        <Button
            v-else
            variant="outline"
            size="icon"
            class="size-11"
            disabled
            :aria-label="$t('Previous day')"
        >
            <ChevronLeft />
        </Button>

        <p class="text-center font-semibold" data-day-label>
            {{ label ?? $t('Today') }}
        </p>

        <Button
            v-if="nextDate"
            as-child
            variant="outline"
            size="icon"
            class="size-11"
        >
            <Link
                :href="dayHref(nextDate)"
                prefetch
                preserve-scroll
                :aria-label="$t('Next day')"
                data-day-nav="next"
            >
                <ChevronRight />
            </Link>
        </Button>
        <Button
            v-else
            variant="outline"
            size="icon"
            class="size-11"
            disabled
            :aria-label="$t('Next day')"
            data-day-nav="next"
        >
            <ChevronRight />
        </Button>
    </nav>
</template>

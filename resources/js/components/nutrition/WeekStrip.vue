<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { index } from '@/actions/App/Modules/Nutrition/Http/Controllers/FoodDayController';
import { formatDate } from '@/lib/format';
import { weekStrip } from '@/lib/week';

/**
 * A Monday-to-Sunday strip of the shown day's week: one tap opens any day of it up to today on the Food page. Days
 * after today, or before the first day the app accepts, are shown faded and cannot be opened. A day with a meal
 * carries a check under its number (and says "logged" to screen readers); today, when another day is shown, has a
 * border.
 */
const props = defineProps<{
    /** The shown day, Y-m-d. */
    date: string;
    today: string;
    /** Days (Y-m-d) of this week with at least one meal. */
    loggedDates: readonly string[];
}>();

const page = usePage();
const locale = computed(() => page.props.locale as string);

// Today has no date in its URL, as the meal saves redirect to it.
const dayHref = (ymd: string) =>
    ymd === props.today ? index() : index({ query: { date: ymd } });

const days = computed(
    () => weekStrip(props.date, props.today, props.loggedDates).days,
);

const weekday = (ymd: string) =>
    formatDate(ymd, locale.value, { weekday: 'short' });
const dayNumber = (ymd: string) =>
    formatDate(ymd, locale.value, { day: 'numeric' });
const fullDate = (ymd: string, isToday: boolean, logged: boolean) => {
    const text = formatDate(ymd, locale.value, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
    const named = isToday ? `${trans('Today')}, ${text}` : text;

    return logged ? trans(':date, logged', { date: named }) : named;
};
</script>

<template>
    <ol class="grid grid-cols-7 gap-0.5" data-week-strip>
        <li v-for="day in days" :key="day.date" class="min-w-0">
            <Link
                v-if="day.openable"
                :href="dayHref(day.date)"
                preserve-scroll
                :aria-label="fullDate(day.date, day.today, day.logged)"
                :aria-current="day.selected ? 'date' : undefined"
                :class="[
                    'flex h-14 flex-col items-center justify-center rounded-xl border text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background',
                    day.selected
                        ? 'border-transparent bg-primary text-primary-foreground'
                        : day.today
                          ? 'border-primary hover:bg-accent'
                          : 'border-transparent hover:bg-accent',
                ]"
                :data-day="day.date"
                :data-logged="day.logged ? '' : undefined"
            >
                <span
                    class="text-xs"
                    :class="
                        day.selected
                            ? 'text-primary-foreground'
                            : 'text-muted-foreground'
                    "
                    >{{ weekday(day.date) }}</span
                >
                <span class="font-semibold tabular-nums">{{
                    dayNumber(day.date)
                }}</span>
                <Check
                    v-if="day.logged"
                    aria-hidden="true"
                    class="mt-0.5 size-3"
                />
                <span v-else class="mt-0.5 size-3" aria-hidden="true" />
            </Link>
            <!-- Days that cannot be opened carry nothing to act on, so screen readers skip them. -->
            <span
                v-else
                aria-hidden="true"
                class="flex h-14 flex-col items-center justify-center border border-transparent text-sm text-muted-foreground/60"
                :data-day="day.date"
                data-day-closed
            >
                <span class="text-xs">{{ weekday(day.date) }}</span>
                <span class="font-semibold tabular-nums">{{
                    dayNumber(day.date)
                }}</span>
                <span class="mt-0.5 size-3" />
            </span>
        </li>
    </ol>
</template>

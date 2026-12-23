<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { index } from '@/actions/App/Modules/Nutrition/Http/Controllers/FoodDayController';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { weekStrip } from '@/lib/week';

/**
 * The shown day ("Today" or its date), a week back and forward, and a Monday-to-Sunday strip of the shown day's
 * week: one tap opens any day of it up to today. Days after today, or before the first day the app accepts, are
 * shown faded and cannot be opened. Away from this week, "Today" jumps back.
 */
const props = defineProps<{
    /** The shown day, Y-m-d. */
    date: string;
    today: string;
}>();

const page = usePage();
const locale = computed(() => page.props.locale as string);

// Today has no date in its URL, as the meal saves redirect to it.
const dayHref = (ymd: string) =>
    ymd === props.today ? index() : index({ query: { date: ymd } });

const strip = computed(() => weekStrip(props.date, props.today));
const showsThisWeek = computed(() => strip.value.days.some((d) => d.today));

const label = computed(() =>
    props.date === props.today
        ? trans('Today')
        : formatDate(props.date, locale.value, {
              weekday: 'short',
              day: 'numeric',
              month: 'short',
              // The year only when it is not this year, so the label stays on one line beside the buttons.
              ...(props.date.slice(0, 4) === props.today.slice(0, 4)
                  ? {}
                  : { year: 'numeric' as const }),
          }),
);

const weekday = (ymd: string) =>
    formatDate(ymd, locale.value, { weekday: 'short' });
const dayNumber = (ymd: string) =>
    formatDate(ymd, locale.value, { day: 'numeric' });
const fullDate = (ymd: string, isToday: boolean) => {
    const text = formatDate(ymd, locale.value, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

    return isToday ? `${trans('Today')}, ${text}` : text;
};
</script>

<template>
    <nav :aria-label="$t('Day')" class="space-y-2">
        <div class="flex items-center gap-2">
            <p class="flex-1 font-semibold" data-day-label>{{ label }}</p>

            <Button v-if="!showsThisWeek" as-child variant="ghost" class="h-11">
                <Link :href="index()" prefetch data-day-nav="today">
                    {{ $t('Today') }}
                </Link>
            </Button>

            <Button
                v-if="strip.previousWeek"
                as-child
                variant="outline"
                size="icon"
                class="size-11"
            >
                <Link
                    :href="dayHref(strip.previousWeek)"
                    prefetch
                    preserve-scroll
                    :aria-label="$t('Previous week')"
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
                :aria-label="$t('Previous week')"
                data-day-nav="previous"
            >
                <ChevronLeft />
            </Button>

            <Button
                v-if="strip.nextWeek"
                as-child
                variant="outline"
                size="icon"
                class="size-11"
            >
                <Link
                    :href="dayHref(strip.nextWeek)"
                    prefetch
                    preserve-scroll
                    :aria-label="$t('Next week')"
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
                :aria-label="$t('Next week')"
                data-day-nav="next"
            >
                <ChevronRight />
            </Button>
        </div>

        <ol class="grid grid-cols-7 gap-1" data-week-strip>
            <li v-for="day in strip.days" :key="day.date">
                <Link
                    v-if="day.openable"
                    :href="dayHref(day.date)"
                    preserve-scroll
                    :aria-label="fullDate(day.date, day.today)"
                    :aria-current="day.selected ? 'date' : undefined"
                    :class="[
                        'flex h-14 flex-col items-center justify-center rounded-xl text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background',
                        day.selected
                            ? 'bg-primary text-primary-foreground'
                            : 'hover:bg-accent',
                    ]"
                    :data-day="day.date"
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
                    <!-- Today, when another day is shown: a dot under its number. -->
                    <span
                        aria-hidden="true"
                        class="mt-0.5 size-1 rounded-full"
                        :class="
                            day.today && !day.selected
                                ? 'bg-primary'
                                : 'bg-transparent'
                        "
                    />
                </Link>
                <!-- Days that cannot be opened carry nothing to act on, so screen readers skip them. -->
                <span
                    v-else
                    aria-hidden="true"
                    class="flex h-14 flex-col items-center justify-center text-sm text-muted-foreground/60"
                    :data-day="day.date"
                    data-day-closed
                >
                    <span class="text-xs">{{ weekday(day.date) }}</span>
                    <span class="font-semibold tabular-nums">{{
                        dayNumber(day.date)
                    }}</span>
                    <span class="mt-0.5 size-1" />
                </span>
            </li>
        </ol>
    </nav>
</template>

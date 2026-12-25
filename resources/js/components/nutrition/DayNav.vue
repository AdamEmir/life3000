<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { index } from '@/actions/App/Modules/Nutrition/Http/Controllers/FoodDayController';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { weekStrip } from '@/lib/week';
import WeekStrip from './WeekStrip.vue';

/**
 * The shown day ("Today" or its date), a week back and forward, and the WeekStrip of the shown day's
 * week (see WeekStrip.vue). Away from this week, "Today" jumps back.
 */
const props = defineProps<{
    /** The shown day, Y-m-d. */
    date: string;
    today: string;
    /** Days (Y-m-d) of the shown week with at least one meal. */
    loggedDates: readonly string[];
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

        <WeekStrip :date="date" :today="today" :logged-dates="loggedDates" />
    </nav>
</template>

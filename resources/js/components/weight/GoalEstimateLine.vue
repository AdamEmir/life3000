<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Target, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import { edit as editBody } from '@/actions/App/Modules/Profile/Http/Controllers/BodyProfileController';
import TextLink from '@/components/TextLink.vue';
import { formatDate, formatKg } from '@/lib/format';
import type { GoalEstimate } from '@/types/weight';

const props = defineProps<{
    estimate: GoalEstimate;
    /** Show the "Set a goal weight" link when there is no goal (the weight page; Today shows nothing). */
    showSetGoal: boolean;
}>();

const page = usePage();
const locale = computed(() => page.props.locale as string);

const goalText = computed(() =>
    props.estimate.goalKg === null
        ? ''
        : formatKg(props.estimate.goalKg, locale.value),
);
const dateText = computed(() =>
    props.estimate.date === null
        ? ''
        : formatDate(props.estimate.date, locale.value),
);
</script>

<template>
    <TextLink
        v-if="estimate.status === 'no_goal' && showSetGoal"
        :href="editBody()"
        class="inline-flex min-h-11 items-center self-start rounded-sm text-sm focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none"
        >{{ $t('Set a goal weight') }}</TextLink
    >
    <div
        v-else-if="estimate.status !== 'no_goal'"
        class="flex min-w-0 flex-col gap-1 text-sm text-muted-foreground"
        data-goal-estimate
    >
        <p class="flex items-start gap-2">
            <Target class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span>
                <template v-if="estimate.status === 'on_track'">{{
                    $t(
                        "At your current pace you'll reach :goal kg around :date.",
                        {
                            goal: goalText,
                            date: dateText,
                        },
                    )
                }}</template>
                <template v-else-if="estimate.status === 'far'">{{
                    $t(
                        'At your current pace your goal is more than 2 years away.',
                    )
                }}</template>
                <template v-else-if="estimate.status === 'not_enough_data'">{{
                    $t('Log a few more days to see an estimate.')
                }}</template>
                <template v-else-if="estimate.status === 'away'">{{
                    $t("You're moving away from your goal.")
                }}</template>
                <template v-else-if="estimate.status === 'steady'">{{
                    $t('Your weight is steady.')
                }}</template>
                <template v-else-if="estimate.status === 'reached'">{{
                    $t("You've reached your goal.")
                }}</template>
            </span>
        </p>
        <p v-if="estimate.tooFast" class="flex items-start gap-2">
            <TriangleAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span>{{ $t("That's faster than the usual safe pace.") }}</span>
        </p>
    </div>
</template>

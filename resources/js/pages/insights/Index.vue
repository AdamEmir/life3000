<script setup lang="ts">
import { Head, usePoll } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import InsightController from '@/actions/App/Modules/Insights/Http/Controllers/InsightController';
import ChatPanel from '@/components/insights/ChatPanel.vue';
import EarlierInsights from '@/components/insights/EarlierInsights.vue';
import ThisWeekCard from '@/components/insights/ThisWeekCard.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import type { ChatMessage, Insight, ThisWeek } from '@/types/insights';

const props = defineProps<{
    /** Whether an AI provider is configured; without one the chat is hidden. */
    available: boolean;
    thisWeek: ThisWeek;
    earlier: Insight[];
    chat: ChatMessage[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Insights',
                href: InsightController.index(),
            },
        ],
    },
});

// While this week's insight or a chat answer is being written, only those two props are fetched again every 2 s.
const { start, stop } = usePoll(
    2000,
    { only: ['thisWeek', 'chat'] },
    { autoStart: false },
);

const writing = computed(
    () =>
        props.thisWeek.insight?.status === 'pending' ||
        props.chat.some((message) => message.status === 'pending'),
);

// Immediate, so a page opened mid-answer polls at once; the poll does nothing on the server and is destroyed with
// the page.
watch(writing, (now) => (now ? start() : stop()), { immediate: true });

// Without a provider an unwritten week has nothing coming: only a ready insight is still worth showing.
const showThisWeek = computed(
    () => props.available || props.thisWeek.insight?.status === 'ready',
);
</script>

<template>
    <Head :title="$t('Insights')" />

    <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
        <h1 class="text-2xl font-semibold">{{ $t('Insights') }}</h1>

        <Alert v-if="!available" class="rounded-2xl">
            <AlertDescription>
                {{ $t("AI insights aren't available right now.") }}
            </AlertDescription>
        </Alert>

        <ThisWeekCard
            v-if="showThisWeek"
            :this-week="thisWeek"
            :available="available"
        />

        <ChatPanel v-if="available" :messages="chat" />

        <EarlierInsights :insights="earlier" />
    </div>
</template>

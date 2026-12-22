<script setup lang="ts">
import { Loader2, RotateCcw, X } from '@lucide/vue';
import { nextTick, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import type { LlmPhase } from '@/composables/useLlmDraft';

/**
 * The state of an AI estimate, announced politely: while estimating a spinner, the caller's text and the seconds
 * so far (hidden from screen readers, it changes every second) with Cancel; when failed the server's message with
 * Try again. The live region is always rendered, so screen readers announce what appears in it. Focus follows the
 * buttons: Cancel when an estimate starts, Try again when it fails.
 */
const props = defineProps<{
    phase: LlmPhase;
    /** The failure sentence, already translated. */
    message: string | null;
    /** Whole seconds since the estimate started. */
    elapsed: number;
    /** Translated, e.g. "Estimating… this takes about 30 seconds." */
    estimatingText: string;
}>();
const emit = defineEmits<{ cancel: []; retry: [] }>();

const root = ref<HTMLElement | null>(null);

function focusButton(name: 'cancel' | 'retry') {
    root.value?.querySelector<HTMLElement>(`[data-ai-${name}]`)?.focus();
}

watch(
    () => props.phase,
    async (phase) => {
        await nextTick();

        if (phase === 'estimating') {
            focusButton('cancel');
        } else if (phase === 'failed') {
            focusButton('retry');
        }
    },
);
</script>

<template>
    <div
        ref="root"
        class="flex flex-wrap items-center justify-between gap-2"
        :data-ai-phase="phase"
    >
        <div
            role="status"
            aria-live="polite"
            class="flex min-w-0 flex-1 items-center gap-2 text-sm"
        >
            <template v-if="phase === 'estimating'">
                <Loader2
                    class="size-4 shrink-0 motion-safe:animate-spin"
                    aria-hidden="true"
                />
                <span>{{ estimatingText }}</span>
                <span
                    class="text-muted-foreground tabular-nums"
                    aria-hidden="true"
                    >{{ elapsed }} s</span
                >
            </template>
            <span
                v-else-if="phase === 'failed'"
                class="text-red-600 dark:text-red-500"
                >{{ message }}</span
            >
        </div>
        <Button
            v-if="phase === 'estimating'"
            type="button"
            variant="outline"
            class="h-11"
            data-ai-cancel
            @click="emit('cancel')"
        >
            <X aria-hidden="true" />
            {{ $t('Cancel') }}
        </Button>
        <Button
            v-else-if="phase === 'failed'"
            type="button"
            variant="outline"
            class="h-11"
            data-ai-retry
            @click="emit('retry')"
        >
            <RotateCcw aria-hidden="true" />
            {{ $t('Try again') }}
        </Button>
    </div>
</template>

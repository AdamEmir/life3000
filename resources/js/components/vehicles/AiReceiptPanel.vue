<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import ReceiptScanController from '@/actions/App/Modules/Vehicles/Http/Controllers/ReceiptScanController';
import InputError from '@/components/InputError.vue';
import AiStatus from '@/components/llm/AiStatus.vue';
import { Button } from '@/components/ui/button';
import { useLlmDraft } from '@/composables/useLlmDraft';
import type { ReceiptEstimate } from '@/types/llm';

/**
 * The top of the "Log service" sheet when a receipt photo was picked: shows the photo, reads it with the AI and hands
 * the estimate to the service form, where the user checks it and presses Save. Nothing is saved here. Unmounting
 * (closing the sheet) revokes the preview and cancels a read still running.
 */
const props = defineProps<{
    vehicleId: number;
    receipt: File;
}>();
const emit = defineEmits<{
    estimated: [estimate: ReceiptEstimate, draftId: number];
}>();

const { phase, draft, message, errors, elapsed, start, retry, cancel, reset } =
    useLlmDraft<ReceiptEstimate>();

const previewUrl = ref<string | null>(null);
const photoError = computed(() => errors.value.photo);

async function scan() {
    await start(ReceiptScanController.store(props.vehicleId), {
        photo: props.receipt,
    });

    // A refused start (over the hourly limit, a bad file): the reason is shown and focused.
    if (errors.value.photo) {
        await nextTick();
        document.getElementById('receipt-ai-error')?.focus();
    }
}

onMounted(() => {
    previewUrl.value = URL.createObjectURL(props.receipt);
    void scan();
});

onBeforeUnmount(() => {
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
    }
});

// The Cancel button is gone at once; with nothing left to do here, the focus goes to the form's first field.
function onCancel() {
    void cancel();
    document.getElementById('record-date')?.focus();
}

// Ready: hand the estimate to the form (which moves the focus to its banner) and go idle.
watch(phase, (now) => {
    const current = draft.value;

    if (now !== 'ready' || !current?.result) {
        return;
    }

    emit('estimated', current.result, current.id);
    reset();
});
</script>

<template>
    <div
        class="space-y-3 rounded-xl border bg-muted/30 p-3"
        data-ai-receipt-panel
    >
        <img
            v-if="previewUrl"
            :src="previewUrl"
            :alt="trans('Your receipt')"
            class="max-h-48 w-auto max-w-full rounded-lg border object-contain"
            data-ai-photo
        />

        <div
            id="receipt-ai-error"
            tabindex="-1"
            aria-live="polite"
            class="outline-none"
        >
            <InputError :message="photoError" />
        </div>
        <Button
            v-if="photoError"
            type="button"
            variant="outline"
            class="h-11"
            data-ai-rescan
            @click="scan"
        >
            {{ $t('Try again') }}
        </Button>

        <AiStatus
            :phase="phase"
            :message="message"
            :elapsed="elapsed"
            :estimating-text="
                trans('Reading the receipt… this takes about 30 seconds.')
            "
            @cancel="onCancel"
            @retry="retry"
        />
    </div>
</template>

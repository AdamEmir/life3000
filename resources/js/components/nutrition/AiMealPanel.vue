<script setup lang="ts">
import { Sparkles } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, ref, watch } from 'vue';
import MealEstimateController from '@/actions/App/Modules/Nutrition/Http/Controllers/MealEstimateController';
import FormActions from '@/components/FormActions.vue';
import InputError from '@/components/InputError.vue';
import AiStatus from '@/components/llm/AiStatus.vue';
import PhotoButton from '@/components/llm/PhotoButton.vue';
import { Button } from '@/components/ui/button';
import { useLlmDraft } from '@/composables/useLlmDraft';
import type { MealEstimate } from '@/types/llm';

/**
 * The AI part of the "Log food" box while an AI provider is configured: Photo and Estimate under the description
 * (`text`, the box FoodTextBox renders), the description's error, and the estimate's progress. Nothing is saved here:
 * the estimate goes to the meal form, where the user checks it and presses Save. Unmounting (closing the sheet)
 * cancels an estimate still running. `estimate()`, `canEstimate` and `textError` are exposed for the box.
 */
const text = defineModel<string>('text', { required: true });
const emit = defineEmits<{
    estimated: [estimate: MealEstimate, draftId: number, photo: File | null];
}>();

const { phase, draft, message, errors, elapsed, start, retry, cancel, reset } =
    useLlmDraft<MealEstimate>();

// The photo being estimated, handed on with the estimate for its preview.
const photo = ref<File | null>(null);
const pickError = ref<string | null>(null);

const estimating = computed(() => phase.value === 'estimating');
const canEstimate = computed(
    () => text.value.trim() !== '' && !estimating.value,
);
const textError = computed(() => errors.value.text);
const photoError = computed(() => pickError.value ?? errors.value.photo);

function focus(id: string) {
    void nextTick(() => document.getElementById(id)?.focus());
}

async function estimateText() {
    if (!canEstimate.value) {
        return;
    }

    photo.value = null;
    pickError.value = null;
    await start(MealEstimateController.text(), { text: text.value });

    if (errors.value.text) {
        focus('meal-text');
    }
}

async function estimatePhoto(file: File) {
    if (estimating.value) {
        return;
    }

    photo.value = file;
    pickError.value = null;
    await start(MealEstimateController.photo(), { photo: file });

    if (errors.value.photo) {
        focus('meal-ai-photo');
    }
}

function onPickError(reason: string) {
    pickError.value = reason;
}

// The Cancel button is gone at once, so the focus goes back to the description without waiting for the request.
function onCancel() {
    void cancel();
    photo.value = null;
    focus('meal-text');
}

// Ready: hand the estimate to the form (which moves the focus to its banner) and get ready for another one.
watch(phase, (now) => {
    const current = draft.value;

    if (now !== 'ready' || !current?.result) {
        return;
    }

    emit('estimated', current.result, current.id, photo.value);
    text.value = '';
    photo.value = null;
    reset();
});

defineExpose({ estimate: estimateText, canEstimate, textError });
</script>

<template>
    <div class="space-y-2" data-ai-meal-panel>
        <div id="meal-text-error" aria-live="polite">
            <InputError :message="textError" />
        </div>

        <FormActions>
            <PhotoButton
                id="meal-ai-photo"
                :label="trans('Photo')"
                :disabled="estimating"
                :aria-describedby="
                    photoError ? 'meal-ai-photo-error' : undefined
                "
                @picked="estimatePhoto"
                @error="onPickError"
            />
            <Button
                type="button"
                class="h-11"
                :disabled="!canEstimate"
                data-ai-estimate
                @click="estimateText"
            >
                <Sparkles aria-hidden="true" />
                {{ $t('Estimate') }}
            </Button>
        </FormActions>
        <div id="meal-ai-photo-error" aria-live="polite">
            <InputError :message="photoError" />
        </div>

        <AiStatus
            :phase="phase"
            :message="message"
            :elapsed="elapsed"
            :estimating-text="trans('Estimating… this takes about 30 seconds.')"
            @cancel="onCancel"
            @retry="retry"
        />
    </div>
</template>

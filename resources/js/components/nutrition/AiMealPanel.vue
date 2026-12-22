<script setup lang="ts">
import { Sparkles } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, ref, watch } from 'vue';
import MealEstimateController from '@/actions/App/Modules/Nutrition/Http/Controllers/MealEstimateController';
import InputError from '@/components/InputError.vue';
import AiStatus from '@/components/llm/AiStatus.vue';
import PhotoButton from '@/components/llm/PhotoButton.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useLlmDraft } from '@/composables/useLlmDraft';
import type { MealEstimate } from '@/types/llm';

/**
 * The top of the "Log food" sheet while an AI provider is configured: describe the meal or take a photo of it, and
 * an AI estimate fills the foods below. Nothing is saved here: the estimate goes to the meal form, where the user
 * checks it and presses Save. Unmounting (closing the sheet) cancels an estimate still running.
 */
const emit = defineEmits<{
    estimated: [estimate: MealEstimate, draftId: number, photo: File | null];
}>();

const { phase, draft, message, errors, elapsed, start, retry, cancel, reset } =
    useLlmDraft<MealEstimate>();

const text = ref('');
// The photo being estimated, handed on with the estimate for its preview.
const photo = ref<File | null>(null);
const pickError = ref<string | null>(null);

const estimating = computed(() => phase.value === 'estimating');
const textError = computed(() => errors.value.text);
const photoError = computed(() => pickError.value ?? errors.value.photo);

const textDescribedBy = computed(() =>
    ['meal-ai-hint', textError.value ? 'meal-ai-text-error' : '']
        .filter(Boolean)
        .join(' '),
);

function focus(id: string) {
    void nextTick(() => document.getElementById(id)?.focus());
}

async function estimateText() {
    if (text.value.trim() === '' || estimating.value) {
        return;
    }

    photo.value = null;
    pickError.value = null;
    await start(MealEstimateController.text(), { text: text.value });

    if (errors.value.text) {
        focus('meal-ai-text');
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
    focus('meal-ai-text');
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
</script>

<template>
    <div class="space-y-3 rounded-xl border bg-muted/30 p-3" data-ai-meal-panel>
        <div class="grid gap-2">
            <Label for="meal-ai-text">{{ $t('Describe what you ate') }}</Label>
            <textarea
                id="meal-ai-text"
                v-model="text"
                rows="2"
                maxlength="1000"
                :placeholder="trans('e.g. 2 roti canai and a teh tarik')"
                :aria-invalid="textError ? 'true' : undefined"
                :aria-describedby="textDescribedBy"
                class="min-h-11 w-full resize-y rounded-md border border-input bg-background px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 md:text-sm dark:bg-input/30 dark:aria-invalid:ring-destructive/40"
            />
            <div id="meal-ai-text-error" aria-live="polite">
                <InputError :message="textError" />
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <Button
                type="button"
                class="h-11"
                :disabled="text.trim() === '' || estimating"
                data-ai-estimate
                @click="estimateText"
            >
                <Sparkles aria-hidden="true" />
                {{ $t('Estimate') }}
            </Button>
            <PhotoButton
                id="meal-ai-photo"
                :label="trans('Take a photo')"
                :disabled="estimating"
                :aria-describedby="
                    photoError ? 'meal-ai-photo-error' : undefined
                "
                @picked="estimatePhoto"
                @error="onPickError"
            />
        </div>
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

        <p id="meal-ai-hint" class="text-sm text-muted-foreground">
            {{ $t('Or add the foods yourself below.') }}
        </p>
    </div>
</template>

<script setup lang="ts">
import { Sparkles, X } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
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
 * (`text`, the box FoodTextBox renders), the description's error, and the estimate's progress. A picked photo is
 * attached first, shown as a thumbnail with Remove, and Estimate sends it with the description as an optional note
 * ("half the rice"); without a photo, Estimate sends the description alone. Nothing is saved here: the estimate goes
 * to the meal form, where the user checks it and presses Save. Unmounting (closing the sheet) cancels an estimate
 * still running. `estimate()`, `canEstimate`, `hasPhoto` and `textError` are exposed for the box.
 */
const text = defineModel<string>('text', { required: true });
const emit = defineEmits<{
    estimated: [estimate: MealEstimate, draftId: number, photo: File | null];
}>();

const { phase, draft, message, errors, elapsed, start, retry, cancel, reset } =
    useLlmDraft<MealEstimate>();

// The attached photo: shown as a thumbnail, sent by Estimate, and handed on with the estimate for its preview.
const photo = ref<File | null>(null);
const photoUrl = ref<string | null>(null);
const pickError = ref<string | null>(null);
// "Photo added: meal.jpg", read out once when a photo is attached.
const announcement = ref('');

watch(photo, (file, _old, onCleanup) => {
    if (!file) {
        photoUrl.value = null;

        return;
    }

    const url = URL.createObjectURL(file);
    photoUrl.value = url;
    onCleanup(() => URL.revokeObjectURL(url));
});
onBeforeUnmount(() => {
    photo.value = null;
});

const estimating = computed(() => phase.value === 'estimating');
const hasPhoto = computed(() => photo.value !== null);
const canEstimate = computed(
    () => (hasPhoto.value || text.value.trim() !== '') && !estimating.value,
);
const textError = computed(() => errors.value.text);
const photoError = computed(() => pickError.value ?? errors.value.photo);

function focus(id: string) {
    void nextTick(() => document.getElementById(id)?.focus());
}

// With a photo: the photo, plus the description as a note when there is one. Without: the description.
async function estimate() {
    if (!canEstimate.value) {
        return;
    }

    pickError.value = null;

    if (photo.value) {
        const note = text.value.trim();
        await start(
            MealEstimateController.photo(),
            note === ''
                ? { photo: photo.value }
                : { photo: photo.value, text: note },
        );

        if (errors.value.photo) {
            focus('meal-ai-photo');
        } else if (errors.value.text) {
            focus('meal-text');
        }

        return;
    }

    await start(MealEstimateController.text(), { text: text.value });

    if (errors.value.text) {
        focus('meal-text');
    }
}

// Attach the photo; the user may add a note in the description, then press Estimate.
function onPicked(file: File) {
    photo.value = file;
    pickError.value = null;
    announcement.value = trans('Photo added: :name', { name: file.name });
}

function removePhoto() {
    photo.value = null;
    announcement.value = '';
    focus('meal-ai-photo');
}

function onPickError(reason: string) {
    pickError.value = reason;
}

// The Cancel button is gone at once, so the focus goes back to the description without waiting for the request.
// The photo stays attached, so Estimate can be pressed again.
function onCancel() {
    void cancel();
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
    announcement.value = '';
    reset();
});

defineExpose({ estimate, canEstimate, hasPhoto, textError });
</script>

<template>
    <div class="space-y-2" data-ai-meal-panel>
        <div id="meal-text-error" aria-live="polite">
            <InputError :message="textError" />
        </div>

        <div
            v-if="photo"
            class="flex items-center gap-3 rounded-xl border bg-card p-2"
            data-ai-photo
        >
            <img
                v-if="photoUrl"
                :src="photoUrl"
                alt=""
                class="size-14 shrink-0 rounded-lg object-cover"
                data-ai-photo-thumb
            />
            <div class="min-w-0 flex-1">
                <p class="text-sm font-medium">{{ $t('Photo added') }}</p>
                <p class="truncate text-xs text-muted-foreground">
                    {{ photo.name }}
                </p>
            </div>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="size-11 shrink-0"
                :disabled="estimating"
                :aria-label="$t('Remove photo')"
                data-ai-photo-remove
                @click="removePhoto"
            >
                <X aria-hidden="true" />
            </Button>
        </div>
        <p class="sr-only" aria-live="polite">{{ announcement }}</p>

        <FormActions>
            <PhotoButton
                id="meal-ai-photo"
                :label="photo ? trans('Change photo') : trans('Photo')"
                :disabled="estimating"
                :aria-describedby="
                    photoError ? 'meal-ai-photo-error' : undefined
                "
                @picked="onPicked"
                @error="onPickError"
            />
            <Button
                type="button"
                class="h-11"
                :disabled="!canEstimate"
                data-ai-estimate
                @click="estimate"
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

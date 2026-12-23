<script setup lang="ts">
import { Sparkles } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, ref, watch } from 'vue';
import MealEstimateController from '@/actions/App/Modules/Nutrition/Http/Controllers/MealEstimateController';
import InputError from '@/components/InputError.vue';
import AiStatus from '@/components/llm/AiStatus.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useLlmDraft } from '@/composables/useLlmDraft';
import type { MealEstimate } from '@/types/llm';

/**
 * "Fix with AI" under the foods of the meal form: the user types what should change ("no egg, half the rice"),
 * the AI returns the fixed list, and the form replaces its rows with it. Nothing is saved here. It stays mounted
 * so editing a row never cancels a running fix; unmounting (closing the sheet) cancels one still running.
 */
const props = defineProps<{
    /** Every row that is not blank, as typed (name may be empty: the AI then names it). */
    foods: Record<string, string>[];
}>();
const emit = defineEmits<{
    refined: [estimate: MealEstimate, draftId: number];
}>();

const { phase, draft, message, errors, elapsed, start, retry, cancel, reset } =
    useLlmDraft<MealEstimate>();

const open = ref(false);
const text = ref('');

const fixing = computed(() => phase.value === 'estimating');
const visible = computed(
    () => props.foods.length > 0 || open.value || phase.value !== 'idle',
);
const error = computed(
    () =>
        errors.value.correction ??
        errors.value.foods ??
        Object.entries(errors.value).find(([key]) =>
            key.startsWith('foods.'),
        )?.[1],
);
const describedBy = computed(() =>
    ['meal-fix-hint', error.value ? 'meal-fix-text-error' : '']
        .filter(Boolean)
        .join(' '),
);

function focus(id: string) {
    void nextTick(() => document.getElementById(id)?.focus());
}

function toggle() {
    open.value = !open.value;

    if (open.value) {
        focus('meal-fix-text');
    }
}

async function fix() {
    if (text.value.trim().length < 2 || fixing.value) {
        return;
    }

    await start(MealEstimateController.refine(), {
        correction: text.value,
        foods: props.foods,
    });

    if (Object.keys(errors.value).length > 0) {
        focus('meal-fix-text');
    }
}

// The Cancel button is gone at once, so the focus goes back to the field without waiting for the request.
function onCancel() {
    void cancel();
    focus('meal-fix-text');
}

// Ready: hand the fixed list to the form (which moves the focus to its banner) and close.
watch(phase, (now) => {
    const current = draft.value;

    if (now !== 'ready' || !current?.result) {
        return;
    }

    emit('refined', current.result, current.id);
    text.value = '';
    open.value = false;
    reset();
});
</script>

<template>
    <div v-show="visible" class="space-y-3" data-fix-with-ai>
        <Button
            type="button"
            variant="outline"
            class="h-11 w-full sm:w-auto"
            :aria-expanded="open"
            aria-controls="meal-fix-panel"
            @click="toggle"
        >
            <Sparkles aria-hidden="true" />
            {{ $t('Fix with AI') }}
        </Button>

        <div
            v-show="open || fixing || phase === 'failed'"
            id="meal-fix-panel"
            class="space-y-3 rounded-xl border bg-muted/30 p-3"
        >
            <div class="grid gap-2">
                <Label for="meal-fix-text">{{
                    $t('What should change?')
                }}</Label>
                <textarea
                    id="meal-fix-text"
                    v-model="text"
                    rows="2"
                    maxlength="500"
                    :placeholder="trans('e.g. no egg, half the rice')"
                    :aria-invalid="error ? 'true' : undefined"
                    :aria-describedby="describedBy"
                    class="min-h-11 w-full resize-y rounded-lg border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background aria-invalid:border-destructive aria-invalid:ring-destructive/20 md:text-sm dark:bg-input/30 dark:aria-invalid:ring-destructive/40"
                />
                <div id="meal-fix-text-error" aria-live="polite">
                    <InputError :message="error" />
                </div>
                <p id="meal-fix-hint" class="text-sm text-muted-foreground">
                    {{
                        $t(
                            'Your foods will be replaced by the fixed list. Nothing is saved until you press Save.',
                        )
                    }}
                </p>
            </div>

            <Button
                type="button"
                class="h-11"
                :disabled="text.trim().length < 2 || fixing"
                @click="fix"
            >
                {{ $t('Fix it') }}
            </Button>

            <AiStatus
                :phase="phase"
                :message="message"
                :elapsed="elapsed"
                :estimating-text="trans('Fixing… this takes about 30 seconds.')"
                @cancel="onCancel"
                @retry="retry"
            />
        </div>
    </div>
</template>

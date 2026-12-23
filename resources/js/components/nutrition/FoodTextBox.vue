<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { computed, ref, useTemplateRef, watch } from 'vue';
import { Label } from '@/components/ui/label';
import AiMealPanel from '@/components/nutrition/AiMealPanel.vue';
import { useMediaQuery } from '@/composables/useMediaQuery';
import { suggestFoods, withoutFragment } from '@/lib/foodSuggest';
import { foodFromPast, foodFromSaved, formatKcal } from '@/lib/nutrition';
import type { MealEstimate } from '@/types/llm';
import type {
    FoodDraft,
    HistoryFood,
    SavedFood,
    Suggestion,
} from '@/types/nutrition';

/**
 * "What did you eat?": a WAI-ARIA combobox over the user's own foods. Focused while empty it lists My foods; while
 * typing it lists the foods matching the one being typed (after the last comma, "+", "and"/"dan" or newline).
 * Picking one adds it as a food row (`add`) and takes that fragment out of the box; the focus stays in the box. After a
 * pick or Esc, a click on the box or ArrowDown opens the list again.
 *
 * With an AI provider, Photo and Estimate sit under the box (AiMealPanel, which does the estimate) and Enter with no
 * suggestion highlighted runs Estimate on a computer (Shift+Enter, and Enter on touch screens, add a line).
 * `history` is undefined until the deferred prop loads; My foods are suggested meanwhile.
 */
const props = defineProps<{
    savedFoods: SavedFood[];
    history?: HistoryFood[];
    locale: string;
    /** Whether an AI provider is configured: Photo and Estimate show. */
    aiAvailable: boolean;
}>();
const emit = defineEmits<{
    add: [foods: FoodDraft[]];
    estimated: [estimate: MealEstimate, draftId: number, photo: File | null];
}>();

const text = ref('');
const open = ref(false);
// The highlighted suggestion, -1 for none.
const active = ref(-1);
const panel = useTemplateRef<InstanceType<typeof AiMealPanel>>('panel');
// False on the server and until mounted: Enter estimates only with a mouse or trackpad.
const finePointer = useMediaQuery('(pointer: fine)');

const suggestions = computed(() =>
    suggestFoods(text.value, props.savedFoods, props.history ?? []),
);
const expanded = computed(() => open.value && suggestions.value.length > 0);

watch(suggestions, () => {
    active.value = -1;
});

const textError = computed(() => panel.value?.textError);
const describedBy = computed(() =>
    ['meal-text-hint', textError.value ? 'meal-text-error' : '']
        .filter(Boolean)
        .join(' '),
);

const optionId = (index: number) => `meal-text-option-${index}`;

// History foods are distinct by name; My foods have ids.
function suggestionKey(suggestion: Suggestion): string {
    return suggestion.kind === 'saved'
        ? `saved-${suggestion.food.id}`
        : `past-${suggestion.food.name}`;
}

function suggestionKcal(suggestion: Suggestion): string {
    return formatKcal(suggestion.food.kcal, props.locale);
}

function close() {
    open.value = false;
    active.value = -1;
}

function onFocus() {
    if (text.value.trim() === '') {
        open.value = true;
    }
}

// A click on the box while it already has the focus fires no focus event: it reopens a list closed by a pick or Esc.
function onClick() {
    open.value = true;
}

// Not v-model: that waits for an IME's composition to end, and Android keyboards compose every word.
function onInput(event: Event) {
    text.value = (event.target as HTMLTextAreaElement).value;
    open.value = true;
    active.value = -1;
}

function pick(suggestion: Suggestion) {
    emit('add', [
        suggestion.kind === 'saved'
            ? foodFromSaved(suggestion.food, 1)
            : foodFromPast(suggestion.food),
    ]);
    text.value = withoutFragment(text.value);
    close();
}

function move(step: 1 | -1) {
    const count = suggestions.value.length;
    active.value =
        active.value === -1 && step === -1
            ? count - 1
            : (active.value + step + count) % count;
}

function onKeydown(event: KeyboardEvent) {
    // An IME is still composing (keyCode 229 covers Safari's committing Enter): the key is the IME's, not ours.
    if (event.isComposing || event.keyCode === 229) {
        return;
    }

    switch (event.key) {
        case 'ArrowDown':
        case 'ArrowUp':
            if (expanded.value) {
                event.preventDefault();
                move(event.key === 'ArrowDown' ? 1 : -1);
            } else if (
                event.key === 'ArrowDown' &&
                suggestions.value.length > 0
            ) {
                // WAI-ARIA combobox: Down opens the list on its first option, Alt+Down opens it without moving.
                event.preventDefault();
                open.value = true;
                active.value = event.altKey ? -1 : 0;
            }

            break;
        case 'Escape':
            // Only the list closes; the sheet stays open (its Escape listener is on the window).
            if (expanded.value) {
                event.preventDefault();
                event.stopPropagation();
                close();
            }

            break;
        case 'Enter': {
            const highlighted = expanded.value
                ? suggestions.value[active.value]
                : undefined;

            if (highlighted) {
                event.preventDefault();
                pick(highlighted);
            } else if (
                !event.shiftKey &&
                finePointer.value &&
                props.aiAvailable
            ) {
                event.preventDefault();
                void panel.value?.estimate();
            }

            break;
        }
    }
}
</script>

<template>
    <div class="space-y-2">
        <Label id="meal-text-label" for="meal-text">{{
            $t('What did you eat?')
        }}</Label>
        <div class="relative">
            <textarea
                id="meal-text"
                :value="text"
                rows="2"
                maxlength="1000"
                role="combobox"
                aria-autocomplete="list"
                :aria-expanded="expanded ? 'true' : 'false'"
                aria-controls="meal-text-suggestions"
                :aria-activedescendant="
                    expanded && active >= 0 ? optionId(active) : undefined
                "
                :placeholder="trans('e.g. 2 roti canai and a teh tarik')"
                :aria-invalid="textError ? 'true' : undefined"
                :aria-describedby="describedBy"
                class="min-h-11 w-full resize-y rounded-lg border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background aria-invalid:border-destructive aria-invalid:ring-destructive/20 md:text-sm dark:bg-input/30 dark:aria-invalid:ring-destructive/40"
                @focus="onFocus"
                @click="onClick"
                @blur="close"
                @input="onInput"
                @keydown="onKeydown"
            />
            <!-- Options keep the focus in the box (mousedown is prevented), so a tap or click picks without a blur. -->
            <ul
                v-show="expanded"
                id="meal-text-suggestions"
                role="listbox"
                aria-labelledby="meal-text-label"
                class="absolute inset-x-0 top-full z-10 mt-1 rounded-lg border bg-popover p-1 text-popover-foreground shadow-md"
            >
                <li
                    v-for="(suggestion, i) in suggestions"
                    :id="optionId(i)"
                    :key="suggestionKey(suggestion)"
                    role="option"
                    :aria-selected="i === active ? 'true' : 'false'"
                    class="flex min-h-11 cursor-pointer items-center rounded-md px-3 text-sm hover:bg-accent hover:text-accent-foreground aria-selected:bg-accent aria-selected:text-accent-foreground"
                    data-suggestion
                    @mousedown.prevent
                    @click="pick(suggestion)"
                >
                    <span class="truncate"
                        >{{ suggestion.food.name }} ·
                        {{ suggestionKcal(suggestion) }} kcal</span
                    >
                </li>
            </ul>
        </div>
        <p id="meal-text-hint" class="text-sm text-muted-foreground">
            {{
                aiAvailable
                    ? $t(
                          'Pick a suggestion, or press Estimate to let AI fill in the foods.',
                      )
                    : $t('Pick a suggestion, or use "+ Add a food" below.')
            }}
        </p>
        <AiMealPanel
            v-if="aiAvailable"
            ref="panel"
            v-model:text="text"
            @estimated="
                (estimate, draftId, photo) =>
                    emit('estimated', estimate, draftId, photo)
            "
        />
    </div>
</template>

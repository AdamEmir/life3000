<script setup lang="ts">
import { Check } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { whenLabel } from '@/lib/foodSuggest';
import { MEAL_TYPE_LABELS, MEAL_TYPES } from '@/lib/nutrition';
import type { MealType } from '@/types/nutrition';

/**
 * The meal's "when": one line ("Lunch · Today") with Change, which reveals the date and the meal choice. Picking a
 * meal with a tap or click closes them again (arrow keys only move the choice, so a keyboard user can go on picking).
 * They open by themselves when either field has an error, and stay open while it shows or the date is not a valid day.
 */
const props = defineProps<{
    today: string;
    locale: string;
    dateError?: string;
    mealTypeError?: string;
}>();
const date = defineModel<string>('date', { required: true });
const mealType = defineModel<MealType>('mealType', { required: true });

const hasError = computed(() =>
    Boolean(props.dateError || props.mealTypeError),
);
const open = ref(hasError.value);

watch(hasError, (now) => {
    if (now) {
        open.value = true;
    }
});

const validDate = computed(() => /^\d{4}-\d{2}-\d{2}$/.test(date.value));

const when = computed(() => {
    if (!validDate.value) {
        return '';
    }

    const label = whenLabel(date.value, props.today, props.locale);

    return label === 'Today' || label === 'Yesterday' ? trans(label) : label;
});

// A real tap or click on a meal (detail > 0); the click a radio gets from the arrow keys or its label has detail 0.
function onMealClick(event: MouseEvent) {
    if (event.detail === 0 || !validDate.value || hasError.value) {
        return;
    }

    open.value = false;
    void nextTick(() => document.getElementById('meal-when-change')?.focus());
}
</script>

<template>
    <div class="space-y-4">
        <div class="flex min-h-11 items-center justify-between gap-2">
            <p id="meal-when" class="font-medium">
                {{ $t(MEAL_TYPE_LABELS[mealType])
                }}<template v-if="when"> · {{ when }}</template>
            </p>
            <Button
                id="meal-when-change"
                type="button"
                variant="ghost"
                class="h-11 px-3"
                :aria-expanded="open ? 'true' : 'false'"
                aria-controls="meal-when-fields"
                aria-describedby="meal-when"
                @click="open = !open"
            >
                {{ $t('Change') }}
            </Button>
        </div>

        <div v-show="open" id="meal-when-fields" class="space-y-4">
            <div class="grid gap-2 sm:w-1/2">
                <Label for="meal-date">{{ $t('Date') }}</Label>
                <Input
                    id="meal-date"
                    v-model="date"
                    type="date"
                    min="2000-01-01"
                    :max="today"
                    class="h-11"
                    required
                    :aria-invalid="dateError ? 'true' : undefined"
                    :aria-describedby="
                        dateError ? 'meal-date-error' : undefined
                    "
                />
                <InputError id="meal-date-error" :message="dateError" />
            </div>

            <fieldset>
                <legend class="mb-2 text-sm font-medium">
                    {{ $t('Meal') }}
                </legend>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    <label
                        v-for="type in MEAL_TYPES"
                        :key="type"
                        class="flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-lg border px-2 text-center text-sm font-medium has-checked:border-primary has-checked:bg-primary has-checked:text-primary-foreground has-focus-visible:ring-2 has-focus-visible:ring-ring has-focus-visible:ring-offset-2 has-focus-visible:ring-offset-background dark:has-checked:border-ring"
                        @click="onMealClick"
                    >
                        <input
                            v-model="mealType"
                            type="radio"
                            name="meal_type"
                            :value="type"
                            class="sr-only"
                            :aria-invalid="mealTypeError ? 'true' : undefined"
                            :aria-describedby="
                                mealTypeError ? 'meal-type-error' : undefined
                            "
                        />
                        <Check
                            v-if="mealType === type"
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        {{ $t(MEAL_TYPE_LABELS[type]) }}
                    </label>
                </div>
                <InputError id="meal-type-error" :message="mealTypeError" />
            </fieldset>
        </div>
    </div>
</template>

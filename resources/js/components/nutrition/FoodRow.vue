<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { BookmarkPlus, Trash2 } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';
import SavedFoodController from '@/actions/App/Modules/Nutrition/Http/Controllers/SavedFoodController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { focusFirstError } from '@/lib/focusFirstError';
import type { FoodDraft } from '@/types/nutrition';

type Field = keyof FoodDraft;

/**
 * One food of the meal form: name and kcal always shown; quantity, unit and protein / carbs / fat behind
 * "Details", which opens itself when one of those fields has an error. "Save to My foods" posts the row as one
 * serving; its errors are shown in the row, beside the field they are about. A low-confidence AI food carries a
 * "Check this" badge beside its name, which also describes the name field.
 */
const props = defineProps<{
    /** 0-based position, for the row's accessible name. */
    index: number;
    /** Keeps element ids unique per row. */
    idPrefix: string;
    /** The meal form's errors for this row (from foods.N.*). */
    errors: Partial<Record<Field, string>>;
    canRemove: boolean;
    /** An AI estimate below LOW_CONFIDENCE: show "Check this". */
    lowConfidence?: boolean;
}>();
const emit = defineEmits<{ remove: [] }>();

const food = defineModel<FoodDraft>('food', { required: true });

const HIDDEN: Field[] = ['quantity', 'unit', 'protein_g', 'carbs_g', 'fat_g'];

const details = [
    { field: 'quantity', label: 'Quantity', inputmode: 'decimal' },
    { field: 'unit', label: 'Unit', inputmode: undefined },
    { field: 'protein_g', label: 'Protein (g)', inputmode: 'decimal' },
    { field: 'carbs_g', label: 'Carbs (g)', inputmode: 'decimal' },
    { field: 'fat_g', label: 'Fat (g)', inputmode: 'decimal' },
] as const;

// "Save to My foods" errors arrive on the saved food's field names.
const saveErrors = ref<Partial<Record<Field, string>>>({});
const saving = ref(false);

const error = (field: Field) => props.errors[field] ?? saveErrors.value[field];

const rowRoot = ref<HTMLElement | null>(null);
const showDetails = ref(false);
const hiddenError = computed(() => HIDDEN.some((field) => error(field)));

watch(
    hiddenError,
    (has) => {
        if (has) {
            showDetails.value = true;
        }
    },
    { immediate: true },
);

const rowName = computed(
    () =>
        food.value.name.trim() ||
        trans('Food :number', { number: String(props.index + 1) }),
);

function saveToMyFoods() {
    router.post(
        SavedFoodController.store.url(),
        {
            name: food.value.name,
            serving_quantity: food.value.quantity,
            serving_unit: food.value.unit,
            kcal: food.value.kcal,
            protein_g: food.value.protein_g,
            carbs_g: food.value.carbs_g,
            fat_g: food.value.fat_g,
        },
        {
            preserveScroll: true,
            onStart: () => {
                saving.value = true;
                saveErrors.value = {};
            },
            onError: (errors) => {
                saveErrors.value = {
                    name: errors.name,
                    quantity: errors.serving_quantity,
                    unit: errors.serving_unit,
                    kcal: errors.kcal,
                    protein_g: errors.protein_g,
                    carbs_g: errors.carbs_g,
                    fat_g: errors.fat_g,
                };
                // A hidden detail field opens "Details" first (the watcher); the helper waits for that render.
                void focusFirstError(rowRoot.value);
            },
            onFinish: () => {
                saving.value = false;
            },
        },
    );
}
</script>

<template>
    <fieldset
        ref="rowRoot"
        class="space-y-2 rounded-xl border p-3"
        :data-food-row="index"
    >
        <legend class="sr-only">{{ rowName }}</legend>

        <div class="grid grid-cols-[1fr_6rem] gap-2">
            <div class="grid content-start gap-1">
                <div class="flex items-center gap-2">
                    <Label :for="`${idPrefix}-name`" class="text-xs">{{
                        $t('Name')
                    }}</Label>
                    <span
                        v-if="lowConfidence"
                        :id="`${idPrefix}-check`"
                        class="inline-flex shrink-0 items-center rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-amber-950 dark:bg-amber-400/20 dark:text-amber-100"
                        data-low-confidence
                        >{{ $t('Check this') }}</span
                    >
                </div>
                <Input
                    :id="`${idPrefix}-name`"
                    v-model="food.name"
                    maxlength="120"
                    autocomplete="off"
                    class="h-11"
                    :aria-invalid="error('name') ? 'true' : undefined"
                    :aria-describedby="
                        [
                            lowConfidence ? `${idPrefix}-check` : '',
                            error('name') ? `${idPrefix}-name-error` : '',
                        ]
                            .filter(Boolean)
                            .join(' ') || undefined
                    "
                    required
                />
                <InputError
                    :id="`${idPrefix}-name-error`"
                    :message="error('name')"
                />
            </div>
            <div class="grid content-start gap-1">
                <Label :for="`${idPrefix}-kcal`" class="text-xs">kcal</Label>
                <Input
                    :id="`${idPrefix}-kcal`"
                    v-model="food.kcal"
                    inputmode="numeric"
                    autocomplete="off"
                    class="h-11"
                    :aria-invalid="error('kcal') ? 'true' : undefined"
                    :aria-describedby="
                        error('kcal') ? `${idPrefix}-kcal-error` : undefined
                    "
                    required
                />
                <InputError
                    :id="`${idPrefix}-kcal-error`"
                    :message="error('kcal')"
                />
            </div>
        </div>

        <div
            v-show="showDetails"
            :id="`${idPrefix}-details`"
            class="grid grid-cols-2 gap-2 sm:grid-cols-5"
        >
            <div
                v-for="detail in details"
                :key="detail.field"
                class="grid content-start gap-1"
            >
                <Label :for="`${idPrefix}-${detail.field}`" class="text-xs">{{
                    $t(detail.label)
                }}</Label>
                <Input
                    :id="`${idPrefix}-${detail.field}`"
                    v-model="food[detail.field]"
                    :inputmode="detail.inputmode"
                    :maxlength="detail.field === 'unit' ? 20 : undefined"
                    autocomplete="off"
                    class="h-11"
                    :aria-invalid="error(detail.field) ? 'true' : undefined"
                    :aria-describedby="
                        error(detail.field)
                            ? `${idPrefix}-${detail.field}-error`
                            : undefined
                    "
                />
                <InputError
                    :id="`${idPrefix}-${detail.field}-error`"
                    :message="error(detail.field)"
                />
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-1">
            <Button
                type="button"
                variant="ghost"
                class="h-11 px-3"
                :aria-expanded="showDetails"
                :aria-controls="`${idPrefix}-details`"
                @click="showDetails = !showDetails"
            >
                {{ showDetails ? $t('Hide details') : $t('Details') }}
            </Button>
            <Button
                type="button"
                variant="ghost"
                class="h-11 px-3"
                :disabled="saving"
                data-save-to-my-foods
                @click="saveToMyFoods"
            >
                <BookmarkPlus />
                {{ $t('Save to My foods') }}
            </Button>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="ml-auto size-11"
                :disabled="!canRemove"
                :aria-label="$t('Remove :food', { food: rowName })"
                @click="emit('remove')"
            >
                <Trash2 />
            </Button>
        </div>
    </fieldset>
</template>

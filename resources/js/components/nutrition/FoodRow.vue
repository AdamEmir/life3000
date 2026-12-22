<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { BookmarkPlus, Info, Trash2 } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';
import SavedFoodController from '@/actions/App/Modules/Nutrition/Http/Controllers/SavedFoodController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { focusFirstError } from '@/lib/focusFirstError';
import { formatScale } from '@/lib/portion';
import type { FoodDraft } from '@/types/nutrition';

type Field = keyof FoodDraft;

/**
 * One food of the meal form: name and kcal always shown; quantity, unit and protein / carbs / fat behind
 * "Details", which opens itself when one of those fields has an error. "Save to My foods" posts the row as one
 * serving; its errors are shown in the row, beside the field they are about. A low-confidence AI food carries a
 * "Check this" badge beside its name, which also describes the name field.
 *
 * A food with AI notes offers "Why these numbers" (closed at first): the portion assumed and one line per number.
 * Typing in the name or one of the numbers drops the notes, since they no longer explain the row; a unit edit keeps
 * them. Every keystroke in the row is reported as `edited`, so the meal form can take the typed numbers as its new
 * portion base.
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
const emit = defineEmits<{ remove: []; edited: [field: Field] }>();

const food = defineModel<FoodDraft>('food', { required: true });

const HIDDEN: Field[] = ['quantity', 'unit', 'protein_g', 'carbs_g', 'fat_g'];

// The fields the AI notes explain: typing in one of them drops the notes.
const NOTED: Field[] = [
    'name',
    'quantity',
    'kcal',
    'protein_g',
    'carbs_g',
    'fat_g',
];

const page = usePage();
const locale = computed(() => page.props.locale as string);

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

// Called on the input event only, so programmatic changes (a portion, a new estimate) never count as an edit.
function onEdited(field: Field) {
    if (NOTED.includes(field) && food.value.ai_reasoning) {
        food.value.ai_reasoning = null;
    }

    emit('edited', field);
}

const showWhy = ref(false);

const whyLines = computed(() => {
    const notes = food.value.ai_reasoning;

    if (!notes) {
        return [];
    }

    return [
        { term: 'kcal', text: notes.kcal },
        { term: trans('Protein'), text: notes.protein },
        { term: trans('Carbs'), text: notes.carbs },
        { term: trans('Fat'), text: notes.fat },
    ].filter((line) => line.text);
});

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
                    @input="onEdited('name')"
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
                    @input="onEdited('kcal')"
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
                    @input="onEdited(detail.field)"
                />
                <InputError
                    :id="`${idPrefix}-${detail.field}-error`"
                    :message="error(detail.field)"
                />
            </div>
        </div>

        <div v-if="food.ai_reasoning" class="space-y-2">
            <Button
                type="button"
                variant="ghost"
                class="h-11 px-3"
                :aria-expanded="showWhy"
                :aria-controls="`${idPrefix}-why`"
                @click="showWhy = !showWhy"
            >
                <Info aria-hidden="true" />
                {{ $t('Why these numbers') }}
            </Button>
            <div
                v-show="showWhy"
                :id="`${idPrefix}-why`"
                class="space-y-2 rounded-lg border p-3 text-sm"
                data-why
            >
                <p v-if="food.ai_reasoning.portion">
                    {{
                        $t('Portion: :portion', {
                            portion: food.ai_reasoning.portion,
                        })
                    }}
                </p>
                <dl v-if="whyLines.length > 0" class="grid gap-1.5">
                    <div v-for="line in whyLines" :key="line.term">
                        <dt class="font-medium">{{ line.term }}</dt>
                        <dd>{{ line.text }}</dd>
                    </div>
                </dl>
                <p
                    v-if="food.ai_reasoning.scale !== 1"
                    class="text-muted-foreground"
                >
                    {{
                        $t(
                            'Scaled ×:factor. These notes describe the amounts before scaling.',
                            {
                                factor: formatScale(
                                    food.ai_reasoning.scale,
                                    locale,
                                ),
                            },
                        )
                    }}
                </p>
            </div>
        </div>
        <InputError
            :id="`${idPrefix}-why-error`"
            :message="error('ai_reasoning')"
            :tabindex="error('ai_reasoning') ? -1 : undefined"
            :data-error-focus="error('ai_reasoning') ? '' : undefined"
        />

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

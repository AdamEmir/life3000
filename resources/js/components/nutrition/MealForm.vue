<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import { Check, Plus, Trash2 } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import MealController from '@/actions/App/Modules/Nutrition/Http/Controllers/MealController';
import MealPhotoController from '@/actions/App/Modules/Nutrition/Http/Controllers/MealPhotoController';
import InputError from '@/components/InputError.vue';
import AiMealPanel from '@/components/nutrition/AiMealPanel.vue';
import FixWithAiPanel from '@/components/nutrition/FixWithAiPanel.vue';
import FoodRow from '@/components/nutrition/FoodRow.vue';
import SaveButton from '@/components/SaveButton.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import { useSaveState } from '@/composables/useSaveState';
import {
    blankFood,
    foodFromEstimate,
    foodFromSaved,
    formatKcal,
    isLowConfidence,
    MEAL_TYPE_LABELS,
    MEAL_TYPES,
    newClientKey,
    parseKcal,
} from '@/lib/nutrition';
import { focusFirstError } from '@/lib/focusFirstError';
import {
    applyPortion,
    PORTION_FACTORS,
    PORTION_LABELS,
    PORTION_TEXT,
    portionBase,
    scalePortion,
} from '@/lib/portion';
import type { PortionBase, PortionFactor } from '@/lib/portion';
import type { MealEstimate } from '@/types/llm';
import type { FoodDraft, Meal, MealType, SavedFood } from '@/types/nutrition';

/**
 * Log or edit a meal: date, meal type, the foods (a "My foods" chip adds one serving as a row), notes behind
 * "More", and a live kcal total. Editing also offers Delete. The page re-keys this form each time its sheet opens,
 * so a new meal's client key is made once per sheet and kept for every retry of its Save.
 *
 * A new meal, while an AI provider is configured, starts with the AI panel: its estimate replaces the blank rows and
 * is appended as foods to check, and Save sends the draft's id so the meal keeps its source (and photo). Editing a
 * meal with a photo shows it.
 *
 * "Portion" scales every food's amount, kcal and macros from a 1× base taken when a factor is first picked, so
 * ½× then 2× is twice the base, not the half. Any typed number or change to the rows makes what is shown the new 1×.
 */
const props = defineProps<{
    meal?: Meal;
    /** Preselected type of a new meal. */
    mealType: MealType;
    /** Date of a new meal (the shown day), Y-m-d. */
    date: string;
    today: string;
    savedFoods: SavedFood[];
    /** Whether an AI provider is configured (the AI panel, new meals only). */
    aiAvailable: boolean;
}>();
const emit = defineEmits<{ done: []; deleted: [mealType: MealType] }>();

const MAX_FOODS = 30;
const FIELDS: (keyof FoodDraft)[] = [
    'name',
    'quantity',
    'unit',
    'kcal',
    'protein_g',
    'carbs_g',
    'fat_g',
];
// Typing in one of these makes the rows as shown the new portion base.
const PORTION_FIELDS: (keyof FoodDraft)[] = [
    'quantity',
    'kcal',
    'protein_g',
    'carbs_g',
    'fat_g',
];

const page = usePage();
const locale = computed(() => page.props.locale as string);
const { confirm } = useConfirm();

const root = ref<HTMLElement | null>(null);
const clientKey = newClientKey();

type Row = { key: number; food: FoodDraft };
let lastKey = 0;
const row = (food: FoodDraft): Row => ({ key: ++lastKey, food });

const rows = ref<Row[]>(
    props.meal
        ? props.meal.items.map((item) =>
              row({
                  name: item.name,
                  quantity: String(item.quantity),
                  unit: item.unit ?? '',
                  kcal: String(item.kcal),
                  protein_g: String(item.proteinG),
                  carbs_g: String(item.carbsG),
                  fat_g: String(item.fatG),
                  ai_confidence:
                      item.aiConfidence === null
                          ? ''
                          : String(item.aiConfidence),
                  ai_reasoning: item.aiReasoning,
              }),
          )
        : [row(blankFood())],
);

const form = useForm({
    eaten_on: props.meal?.eatenOn ?? props.date,
    meal_type: props.meal?.mealType ?? props.mealType,
    notes: props.meal?.notes ?? '',
});
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

const showNotes = ref(Boolean(props.meal?.notes));
const save = useSaveState();

// The rows in the order they were sent, so foods.2.kcal lands on the row that was third when Save was tapped.
const sentKeys = ref<number[]>([]);

function rowErrors(key: number): Partial<Record<keyof FoodDraft, string>> {
    const index = sentKeys.value.indexOf(key);

    if (index === -1) {
        return {};
    }

    // The notes' errors arrive on their own keys (foods.N.ai_reasoning.kcal); the row shows the first.
    const notesPrefix = `foods.${index}.ai_reasoning`;
    const notesKey = Object.keys(errors.value).find(
        (key) => key.startsWith(notesPrefix) && errors.value[key],
    );

    return {
        ...Object.fromEntries(
            FIELDS.map((field) => [
                field,
                errors.value[`foods.${index}.${field}`],
            ]),
        ),
        ai_reasoning: notesKey ? errors.value[notesKey] : undefined,
    };
}

const total = computed(() =>
    rows.value.reduce((sum, r) => sum + (parseKcal(r.food.kcal) ?? 0), 0),
);

// The portion picked and each row's 1× numbers (by row key), taken on the first pick, when there is no base yet.
const portion = ref<PortionFactor>(1);
const portionSnapshot = ref<Map<number, PortionBase> | null>(null);

const showPortion = computed(() => rows.value.some((r) => !isBlank(r.food)));

/** Shows every row at `factor` of its base, snapshotting the rows as shown when there is no base yet. */
function setPortion(factor: PortionFactor) {
    if (portionSnapshot.value === null) {
        // A blank row keeps its default amount: it is never scaled behind the user's back.
        portionSnapshot.value = new Map(
            rows.value
                .filter((r) => !isBlank(r.food))
                .map((r) => [r.key, portionBase(r.food)]),
        );
    }

    for (const r of rows.value) {
        const base = portionSnapshot.value.get(r.key);

        if (base) {
            r.food = applyPortion(r.food, scalePortion(base, factor));
        }
    }

    portion.value = factor;
}

/** Makes the rows as shown the new 1×: called whenever the numbers or the rows change by other means. */
function rebase() {
    portionSnapshot.value = null;
    portion.value = 1;
}

function onRowEdited(field: keyof FoodDraft) {
    if (PORTION_FIELDS.includes(field)) {
        rebase();
    }
}

async function addRow() {
    rebase();
    const added = row(blankFood());
    rows.value.push(added);
    await nextTick();
    document.getElementById(`meal-food-${added.key}-name`)?.focus();
}

function removeRow(key: number) {
    rebase();
    rows.value = rows.value.filter((r) => r.key !== key);
}

// "My foods": a tap adds one serving; it fills the first row while that is still empty.
const filter = ref('');
const chips = computed(() => {
    const needle = filter.value.trim().toLowerCase();

    return needle === ''
        ? props.savedFoods
        : props.savedFoods.filter((f) => f.name.toLowerCase().includes(needle));
});

function addSaved(food: SavedFood) {
    rebase();
    const only = rows.value.length === 1 ? rows.value[0] : undefined;

    if (only && only.food.name === '' && only.food.kcal === '') {
        only.food = foodFromSaved(food, 1);
    } else if (rows.value.length < MAX_FOODS) {
        rows.value.push(row(foodFromSaved(food, 1)));
    }
}

// The AI estimate the foods came from (the latest one wins); Save sends it so the meal keeps its source and photo.
const draftId = ref<number | null>(null);
const photoUrl = ref<string | null>(null);
// A saved meal's photo that failed to load (its file is gone) is hidden rather than shown broken.
const savedPhotoFailed = ref(false);

const isBlank = (food: FoodDraft) =>
    [food.name, food.kcal, food.protein_g, food.carbs_g, food.fat_g].every(
        (value) => value.trim() === '',
    );

// What "Fix with AI" is sent: every row that is not blank, as typed (an unnamed row is named by the AI).
const fixFoods = computed(() =>
    rows.value
        .filter((r) => !isBlank(r.food))
        .map((r) => ({
            name: r.food.name,
            quantity: r.food.quantity,
            unit: r.food.unit,
            kcal: r.food.kcal,
            protein_g: r.food.protein_g,
            carbs_g: r.food.carbs_g,
            fat_g: r.food.fat_g,
        })),
);

// Which AI result the banner is about, once one has filled the rows.
const reviewing = ref<'estimate' | 'fix' | null>(null);

function revokePhoto() {
    if (photoUrl.value) {
        URL.revokeObjectURL(photoUrl.value);
        photoUrl.value = null;
    }
}

onBeforeUnmount(revokePhoto);

async function onEstimated(
    estimate: MealEstimate,
    id: number,
    photo: File | null,
) {
    rebase();
    const kept = rows.value.filter((r) => !isBlank(r.food));
    const room = Math.max(0, MAX_FOODS - kept.length);
    const added = estimate.foods
        .slice(0, room)
        .map((food) => row(foodFromEstimate(food)));

    rows.value =
        kept.length + added.length > 0
            ? [...kept, ...added]
            : [row(blankFood())];
    draftId.value = id;
    reviewing.value = 'estimate';

    revokePhoto();
    photoUrl.value = photo ? URL.createObjectURL(photo) : null;

    await nextTick();
    document.getElementById('meal-ai-banner')?.focus();
}

async function onRefined(estimate: MealEstimate, id: number) {
    rebase();
    const fixed = estimate.foods
        .slice(0, MAX_FOODS)
        .map((food) => row(foodFromEstimate(food)));

    rows.value = fixed.length > 0 ? fixed : [row(blankFood())];

    // A new meal's manual rows become an AI text meal; an existing estimate (and its photo) stays the source, and
    // an edit never sends a draft.
    if (!props.meal && draftId.value === null) {
        draftId.value = id;
    }

    reviewing.value = 'fix';

    await nextTick();
    document.getElementById('meal-ai-banner')?.focus();
}

function submit() {
    sentKeys.value = rows.value.map((r) => r.key);

    form.transform((data) => ({
        ...data,
        ...(props.meal
            ? {}
            : { client_key: clientKey, draft_id: draftId.value }),
        foods: rows.value.map((r) => ({
            ...r.food,
            ai_confidence: r.food.ai_confidence ?? '',
            ai_reasoning: r.food.ai_reasoning ?? null,
        })),
    })).submit(
        props.meal
            ? MealController.update(props.meal.id)
            : MealController.store(),
        {
            preserveScroll: true,
            onStart: save.start,
            onSuccess: () => {
                save.succeed();
                emit('done');
            },
            onError: (refused) => {
                if (refused.notes) {
                    showNotes.value = true;
                }

                // The estimate is gone or not ready (expired, pruned): the next Save sends the foods as typed.
                if (refused.draft_id) {
                    draftId.value = null;
                }

                void focusFirstError(root.value);
            },
            onFinish: save.finish,
        },
    );
}

async function destroy() {
    const meal = props.meal;

    if (!meal) {
        return;
    }

    const ok = await confirm({
        title: trans('Delete this meal?'),
        text: meal.items.map((item) => item.name).join(', '),
        confirmText: trans('Delete'),
        cancelText: trans('Cancel'),
        danger: true,
    });

    if (ok) {
        router.delete(MealController.destroy.url(meal.id), {
            preserveScroll: true,
            onSuccess: () => emit('deleted', meal.mealType),
        });
    }
}
</script>

<template>
    <form ref="root" class="space-y-4" @submit.prevent="submit">
        <AiMealPanel v-if="aiAvailable && !meal" @estimated="onEstimated" />

        <img
            v-if="meal?.hasPhoto && !savedPhotoFailed"
            :src="MealPhotoController.show.url(meal.id)"
            :alt="$t('Photo of this meal')"
            loading="lazy"
            class="max-h-48 w-auto max-w-full rounded-lg border object-contain"
            data-meal-photo
            @error="savedPhotoFailed = true"
        />

        <div class="grid gap-2 sm:w-1/2">
            <Label for="meal-date">{{ $t('Date') }}</Label>
            <Input
                id="meal-date"
                v-model="form.eaten_on"
                type="date"
                min="2000-01-01"
                :max="today"
                class="h-11"
                required
                :aria-invalid="form.errors.eaten_on ? 'true' : undefined"
                :aria-describedby="
                    form.errors.eaten_on ? 'meal-date-error' : undefined
                "
            />
            <InputError id="meal-date-error" :message="form.errors.eaten_on" />
        </div>

        <fieldset>
            <legend class="mb-2 text-sm font-medium">{{ $t('Meal') }}</legend>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                <label
                    v-for="type in MEAL_TYPES"
                    :key="type"
                    class="flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-lg border px-2 text-center text-sm font-medium has-checked:border-primary has-checked:bg-primary has-checked:text-primary-foreground has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50 dark:has-checked:border-ring"
                >
                    <input
                        v-model="form.meal_type"
                        type="radio"
                        name="meal_type"
                        :value="type"
                        class="sr-only"
                        :aria-invalid="
                            form.errors.meal_type ? 'true' : undefined
                        "
                        :aria-describedby="
                            form.errors.meal_type
                                ? 'meal-type-error'
                                : undefined
                        "
                    />
                    <Check
                        v-if="form.meal_type === type"
                        class="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {{ $t(MEAL_TYPE_LABELS[type]) }}
                </label>
            </div>
            <InputError id="meal-type-error" :message="form.errors.meal_type" />
        </fieldset>

        <section
            v-if="savedFoods.length > 0"
            aria-labelledby="meal-my-foods-title"
            class="space-y-2"
        >
            <h3 id="meal-my-foods-title" class="text-sm font-medium">
                {{ $t('My foods') }}
            </h3>
            <Input
                v-if="savedFoods.length > 8"
                v-model="filter"
                type="search"
                class="h-11"
                :placeholder="$t('Filter My foods')"
                :aria-label="$t('Filter My foods')"
            />
            <ul class="flex max-h-36 flex-wrap gap-2 overflow-y-auto p-0.5">
                <li v-for="food in chips" :key="food.id">
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center gap-1.5 rounded-full border px-3 text-sm outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        :aria-label="$t('Add :food', { food: food.name })"
                        data-saved-chip
                        @click="addSaved(food)"
                    >
                        <Plus class="size-4" aria-hidden="true" />
                        {{ food.name }}
                    </button>
                </li>
            </ul>
            <p v-if="chips.length === 0" class="text-sm text-muted-foreground">
                {{ $t('No food matches.') }}
            </p>
        </section>

        <fieldset class="space-y-2">
            <legend class="mb-2 text-sm font-medium">{{ $t('Foods') }}</legend>
            <div
                v-if="draftId !== null || reviewing !== null || errors.draft_id"
                class="flex flex-wrap items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 p-3 dark:border-amber-400/40 dark:bg-amber-400/10"
            >
                <p
                    id="meal-ai-banner"
                    tabindex="-1"
                    class="min-w-0 flex-1 text-sm font-medium text-amber-950 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:text-amber-100"
                >
                    {{
                        reviewing === 'fix'
                            ? $t('AI fix: check the amounts, then save.')
                            : $t('AI estimate: check the amounts, then save.')
                    }}
                </p>
                <img
                    v-if="photoUrl"
                    :src="photoUrl"
                    :alt="$t('Your photo')"
                    class="max-h-48 w-auto max-w-full rounded-lg object-contain"
                    data-ai-photo
                />
                <InputError
                    id="meal-draft-error"
                    class="w-full"
                    :message="errors.draft_id"
                    :tabindex="errors.draft_id ? -1 : undefined"
                    :data-error-focus="errors.draft_id ? '' : undefined"
                />
            </div>
            <FoodRow
                v-for="(r, i) in rows"
                :key="r.key"
                v-model:food="r.food"
                :index="i"
                :id-prefix="`meal-food-${r.key}`"
                :errors="rowErrors(r.key)"
                :can-remove="rows.length > 1"
                :low-confidence="isLowConfidence(r.food)"
                @remove="removeRow(r.key)"
                @edited="onRowEdited"
            />
            <InputError
                id="meal-foods-error"
                :message="errors.foods"
                :tabindex="errors.foods ? -1 : undefined"
                :data-error-focus="errors.foods ? '' : undefined"
            />
            <Button
                type="button"
                variant="outline"
                class="h-11"
                :disabled="rows.length >= MAX_FOODS"
                @click="addRow"
            >
                <Plus />
                {{ $t('Add food') }}
            </Button>
        </fieldset>

        <fieldset v-if="showPortion" aria-describedby="meal-portion-hint">
            <legend class="text-sm font-medium">{{ $t('Portion') }}</legend>
            <p
                id="meal-portion-hint"
                class="mb-2 text-sm text-muted-foreground"
            >
                {{ $t("Scales every food's amount, kcal and macros.") }}
            </p>
            <div class="grid grid-cols-4 gap-2">
                <label
                    v-for="factor in PORTION_FACTORS"
                    :key="factor"
                    class="flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-lg border px-2 text-center text-sm font-medium tabular-nums has-checked:border-primary has-checked:bg-primary has-checked:text-primary-foreground has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50 dark:has-checked:border-ring"
                >
                    <input
                        type="radio"
                        name="meal_portion"
                        :value="factor"
                        :checked="portion === factor"
                        class="sr-only"
                        :aria-label="$t(PORTION_LABELS[factor])"
                        @change="setPortion(factor)"
                    />
                    <Check
                        v-if="portion === factor"
                        class="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {{ PORTION_TEXT[factor] }}
                </label>
            </div>
        </fieldset>

        <FixWithAiPanel
            v-if="aiAvailable"
            :foods="fixFoods"
            @refined="onRefined"
        />

        <div>
            <Button
                type="button"
                variant="ghost"
                class="h-11 px-3"
                :aria-expanded="showNotes"
                aria-controls="meal-more"
                @click="showNotes = !showNotes"
            >
                {{ showNotes ? $t('Less') : $t('More') }}
            </Button>
            <div v-show="showNotes" id="meal-more" class="grid gap-2 pt-2">
                <Label for="meal-notes">{{ $t('Notes') }}</Label>
                <Input
                    id="meal-notes"
                    v-model="form.notes"
                    maxlength="500"
                    class="h-11"
                    :aria-invalid="form.errors.notes ? 'true' : undefined"
                    :aria-describedby="
                        form.errors.notes ? 'meal-notes-error' : undefined
                    "
                />
                <InputError
                    id="meal-notes-error"
                    :message="form.errors.notes"
                />
            </div>
        </div>

        <div class="flex items-center justify-between gap-3 border-t pt-4">
            <p class="text-sm">
                {{ $t('Total') }}
                <span class="text-lg font-semibold tabular-nums" data-meal-total
                    >{{ formatKcal(total, locale) }} kcal</span
                >
            </p>
            <SaveButton :state="save.state.value" class="h-11" />
        </div>

        <Button
            v-if="meal"
            type="button"
            variant="ghost"
            class="h-11 w-full text-red-600 hover:text-red-700 dark:text-red-500 dark:hover:text-red-400"
            @click="destroy"
        >
            <Trash2 />
            {{ $t('Delete meal') }}
        </Button>
    </form>
</template>

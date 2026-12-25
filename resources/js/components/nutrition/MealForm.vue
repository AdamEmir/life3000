<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import { Check, Plus, Trash2 } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import MealController from '@/actions/App/Modules/Nutrition/Http/Controllers/MealController';
import MealPhotoController from '@/actions/App/Modules/Nutrition/Http/Controllers/MealPhotoController';
import FormActions from '@/components/FormActions.vue';
import InputError from '@/components/InputError.vue';
import FixWithAiPanel from '@/components/nutrition/FixWithAiPanel.vue';
import FoodRow from '@/components/nutrition/FoodRow.vue';
import FoodTextBox from '@/components/nutrition/FoodTextBox.vue';
import MealWhenLine from '@/components/nutrition/MealWhenLine.vue';
import NutrientIcon from '@/components/nutrition/NutrientIcon.vue';
import UsualMealChips from '@/components/nutrition/UsualMealChips.vue';
import SaveButton from '@/components/SaveButton.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import { useSaveState } from '@/composables/useSaveState';
import {
    blankFood,
    foodFromEstimate,
    formatGrams,
    formatKcal,
    isLowConfidence,
    newClientKey,
    parseDecimal,
    parseKcal,
    toPostedFood,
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
import type {
    BackgroundTarget,
    FoodDraft,
    HistoryFood,
    Meal,
    MealType,
    SavedFood,
    UsualMeals,
} from '@/types/nutrition';

/**
 * Log or edit a meal: when (a "Lunch · Today" line whose Change reveals the date and meal type), the foods, a note
 * behind "+ Add a note", and the footer: Delete meal (editing only) on the far left, then Cancel and "Save N kcal"
 * (the live total) on the right. The page re-keys this form each time its sheet opens, so a new meal's client key is
 * made once per sheet and kept for every retry of its Save.
 *
 * A new meal starts small, with no rows: "Eat these again" (usual meals of the chosen type), the "What did you eat?"
 * box, which suggests the user's own foods, and "+ Add a food". A chip or a suggestion appends its foods as rows
 * (addFoods), announced to screen readers ("Added …"). While an AI provider is configured the box also offers Photo
 * and Estimate: an estimate replaces the blank rows and is appended as foods to check, and Save sends the draft's id so
 * the meal keeps its source (and photo); removing every row forgets the draft. The form "grows" once it has a row: the
 * food list, "+ Add a note" and Save show (until then the footer has only Cancel, so Estimate is the one main button),
 * then the portion and Fix with AI once a row has something in it. An edit opens grown, without the usual meals or the
 * "What did you eat?" box: its foods change by hand or with Fix with AI. A meal with a photo shows it.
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
    /** Deferred: undefined until loaded. Chips for a new meal. */
    usualMeals?: UsualMeals;
    /** Deferred: undefined until loaded. Suggestions in "What did you eat?". */
    foodHistory?: HistoryFood[];
    /** Whether an AI provider is configured (Photo and Estimate, new meals only). */
    aiAvailable: boolean;
}>();
const emit = defineEmits<{
    done: [];
    deleted: [mealType: MealType];
    cancel: [];
}>();

const MAX_FOODS = 30;
const FIELDS: (keyof FoodDraft)[] = [
    'name',
    'quantity',
    'unit',
    'kcal',
    'protein_g',
    'carbs_g',
    'fat_g',
    'sugar_g',
    'added_sugar_g',
    'fibre_g',
    'sodium_mg',
];
// Typing in one of these makes the rows as shown the new portion base.
const PORTION_FIELDS: (keyof FoodDraft)[] = [
    'quantity',
    'kcal',
    'protein_g',
    'carbs_g',
    'fat_g',
    'sugar_g',
    'added_sugar_g',
    'fibre_g',
    'sodium_mg',
];

const page = usePage();
const locale = computed(() => page.props.locale as string);
const { confirm } = useConfirm();

const root = ref<HTMLElement | null>(null);
const clientKey = newClientKey();

// Closing the sheet mid-estimate saves the meal by itself, to the day and meal shown, once with this form's key.
const keepTo = (): BackgroundTarget => ({
    meal_type: form.meal_type,
    eaten_on: form.eaten_on,
    client_key: clientKey,
});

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
                  sugar_g: item.sugarG === null ? '' : String(item.sugarG),
                  added_sugar_g:
                      item.addedSugarG === null ? '' : String(item.addedSugarG),
                  fibre_g: item.fibreG === null ? '' : String(item.fibreG),
                  sodium_mg:
                      item.sodiumMg === null ? '' : String(item.sodiumMg),
                  ai_confidence:
                      item.aiConfidence === null
                          ? ''
                          : String(item.aiConfidence),
                  ai_reasoning: item.aiReasoning,
                  // A saved meal does not record where a row came from: only its AI confidence says "AI".
                  ...(item.aiConfidence === null
                      ? {}
                      : { origin: 'ai' as const }),
              }),
          )
        : [],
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

// The summary card's macro tiles: each macro's total over the rows, in whole grams (blank or unreadable counts as 0).
const macroTotals = computed(() => {
    const sum = (field: 'protein_g' | 'carbs_g' | 'fat_g') =>
        rows.value.reduce(
            (total, r) => total + (parseDecimal(r.food[field]) ?? 0),
            0,
        );
    const grams = (value: number) =>
        `${formatGrams(Math.round(value), locale.value)} g`;

    return [
        {
            label: trans('Protein'),
            grams: grams(sum('protein_g')),
            nutrient: 'protein' as const,
        },
        {
            label: trans('Carbs'),
            grams: grams(sum('carbs_g')),
            nutrient: 'carbs' as const,
        },
        {
            label: trans('Fat'),
            grams: grams(sum('fat_g')),
            nutrient: 'fat' as const,
        },
    ];
});

// "Save :kcal kcal" around the live total, which is its own element (data-meal-total).
const saveLabel = computed(() => {
    const [before = '', after = ''] = trans('Save :kcal kcal').split(':kcal');

    return [before, after];
});

// The portion picked and each row's 1× numbers (by row key), taken on the first pick, when there is no base yet.
const portion = ref<PortionFactor>(1);
const portionSnapshot = ref<Map<number, PortionBase> | null>(null);

const showPortion = computed(() => rows.value.some((r) => !isBlank(r.food)));

// The "grown" form: the food list, "+ Add a note" and "Save N kcal" show once there is a row (a blank one from
// "+ Add a food" too, so its fields can be typed in), always on an edit, and when Save was refused for having no food.
// The portion and Fix with AI wait for a row with something in it (showPortion; FixWithAiPanel hides itself without
// foods).
const grown = computed(
    () =>
        Boolean(props.meal) ||
        rows.value.length > 0 ||
        Boolean(errors.value.foods),
);

// An edit keeps at least one food (the server refuses an empty meal); a new meal may go back to having none.
const canRemove = computed(() => !props.meal || rows.value.length > 1);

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

/**
 * Removes a row and moves focus to the row that took its place (or the one before; the text box when none is left).
 * With the last row gone the AI draft goes too (only a new meal can lose every row): foods added afterwards are not
 * the estimate's, so they are saved as typed, without its banner or photo.
 */
async function removeRow(key: number) {
    rebase();
    const index = rows.value.findIndex((r) => r.key === key);
    rows.value = rows.value.filter((r) => r.key !== key);

    if (rows.value.length === 0) {
        forgetDraft();
    }

    await nextTick();

    const next = rows.value[Math.min(index, rows.value.length - 1)];
    document
        .getElementById(next ? `meal-food-${next.key}-name` : 'meal-text')
        ?.focus();
}

async function addNote() {
    showNotes.value = true;
    await nextTick();
    document.getElementById('meal-notes')?.focus();
}

// What the polite live region last said: a chip or a suggestion adds rows away from the focus, which stays put.
const announcement = ref('');

/** Says `message` in the live region, emptying it first so the same words twice are read twice. */
async function announce(message: string) {
    announcement.value = '';
    await nextTick();
    announcement.value = message;
}

/**
 * Appends foods (a usual meal or a suggestion) as rows, up to MAX_FOODS, first dropping the rows that are completely
 * blank (the starting one), and announces them. It leaves the AI draft and its banner alone. The added rows are not
 * scaled: as with any change to the rows, the portion resets to 1× with the rows as shown as the new base.
 */
function addFoods(drafts: FoodDraft[]) {
    if (drafts.length === 0) {
        return;
    }

    rebase();

    const kept = rows.value.filter((r) => !isBlank(r.food));
    const added = drafts.slice(0, Math.max(0, MAX_FOODS - kept.length));

    rows.value = [...kept, ...added.map(row)];

    if (added.length > 0) {
        void announce(
            trans('Added :foods', {
                foods: added.map((food) => food.name).join(', '),
            }),
        );
    }
}

// "Eat these again" for the chosen meal type: undefined while loading.
const usualForType = computed(() =>
    props.usualMeals ? (props.usualMeals[form.meal_type] ?? []) : undefined,
);

// The AI estimate the foods came from (the latest one wins); Save sends it so the meal keeps its source and photo.
const draftId = ref<number | null>(null);
const photoUrl = ref<string | null>(null);
// A saved meal's photo that failed to load (its file is gone) is hidden rather than shown broken.
const savedPhotoFailed = ref(false);

// Estimate closes the sheet (the meal is saved by itself) only while no food is in the form, so none is lost.
const formEmpty = computed(() => rows.value.every((r) => isBlank(r.food)));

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

/** Drops the AI draft the rows came from, with its banner and photo preview. */
function forgetDraft() {
    draftId.value = null;
    reviewing.value = null;
    revokePhoto();
}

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
            ...toPostedFood(r.food),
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
        <MealWhenLine
            v-model:date="form.eaten_on"
            v-model:meal-type="form.meal_type"
            :today="today"
            :locale="locale"
            :date-error="form.errors.eaten_on"
            :meal-type-error="form.errors.meal_type"
        />

        <UsualMealChips
            v-if="!meal"
            :meals="usualForType"
            :locale="locale"
            @add="addFoods"
        />
        <!-- A new meal only: an edit changes its foods by hand or with Fix with AI. -->
        <FoodTextBox
            v-if="!meal"
            :saved-foods="savedFoods"
            :history="foodHistory"
            :locale="locale"
            :ai-available="aiAvailable"
            :keep-to="keepTo"
            :auto-keep="formEmpty"
            @kept="emit('done')"
            @add="addFoods"
            @estimated="onEstimated"
        />
        <p class="sr-only" aria-live="polite" data-meal-announcer>
            {{ announcement }}
        </p>

        <img
            v-if="meal?.hasPhoto && !savedPhotoFailed"
            :src="MealPhotoController.show.url(meal.id)"
            :alt="$t('Photo of this meal')"
            loading="lazy"
            class="max-h-48 w-auto max-w-full rounded-lg border object-contain"
            data-meal-photo
            @error="savedPhotoFailed = true"
        />

        <fieldset v-if="grown" class="space-y-2">
            <legend class="mb-2 text-sm font-medium">{{ $t('Foods') }}</legend>
            <div
                v-if="draftId !== null || reviewing !== null || errors.draft_id"
                class="flex flex-wrap items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 p-3 dark:border-amber-400/40 dark:bg-amber-400/10"
            >
                <p
                    id="meal-ai-banner"
                    tabindex="-1"
                    class="min-w-0 flex-1 text-sm font-medium text-amber-950 outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background dark:text-amber-100"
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
            <section
                v-if="showPortion"
                class="rounded-xl border bg-card p-4"
                aria-labelledby="meal-summary-title"
                data-meal-summary
            >
                <h3
                    id="meal-summary-title"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('Meal total') }}
                </h3>
                <p class="mt-1 text-3xl font-semibold tabular-nums">
                    {{ formatKcal(total, locale) }}
                    <span class="text-base font-normal text-muted-foreground"
                        >kcal</span
                    >
                </p>
                <dl class="mt-3 grid grid-cols-3 gap-2">
                    <div
                        v-for="macro in macroTotals"
                        :key="macro.label"
                        class="rounded-lg bg-muted p-2"
                    >
                        <dt
                            class="flex items-center gap-1.5 text-xs text-muted-foreground"
                        >
                            <NutrientIcon :nutrient="macro.nutrient" />{{
                                macro.label
                            }}
                        </dt>
                        <dd class="text-lg font-semibold tabular-nums">
                            {{ macro.grams }}
                        </dd>
                    </div>
                </dl>
            </section>
            <FoodRow
                v-for="(r, i) in rows"
                :key="r.key"
                v-model:food="r.food"
                :index="i"
                :id-prefix="`meal-food-${r.key}`"
                :errors="rowErrors(r.key)"
                :can-remove="canRemove"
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
        </fieldset>

        <div class="flex flex-wrap gap-x-2">
            <Button
                type="button"
                variant="ghost"
                class="h-11 px-3"
                :disabled="rows.length >= MAX_FOODS"
                data-add-food
                @click="addRow"
            >
                <Plus aria-hidden="true" />
                {{ $t('Add a food') }}
            </Button>
            <Button
                v-if="grown && !showNotes"
                type="button"
                variant="ghost"
                class="h-11 px-3"
                data-add-note
                @click="addNote"
            >
                <Plus aria-hidden="true" />
                {{ $t('Add a note') }}
            </Button>
        </div>

        <div v-show="showNotes" class="grid gap-2">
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
            <InputError id="meal-notes-error" :message="form.errors.notes" />
        </div>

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
                    class="flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-lg border px-2 text-center text-sm font-medium tabular-nums has-checked:border-primary has-checked:bg-primary has-checked:text-primary-foreground has-focus-visible:ring-2 has-focus-visible:ring-ring has-focus-visible:ring-offset-2 has-focus-visible:ring-offset-background dark:has-checked:border-ring"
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

        <FormActions class="border-t pt-4">
            <template v-if="meal" #destructive>
                <!-- On phones only the bin shows, so Delete fits on the row with Cancel and Save; the name stays "Delete meal". -->
                <Button
                    type="button"
                    variant="ghost"
                    class="h-11 text-destructive-text hover:text-destructive-text max-sm:w-11 max-sm:px-0"
                    @click="destroy"
                >
                    <Trash2 aria-hidden="true" />
                    <span class="max-sm:sr-only">{{ $t('Delete meal') }}</span>
                </Button>
            </template>
            <Button
                type="button"
                variant="outline"
                class="h-11 rounded-xl"
                @click="emit('cancel')"
            >
                {{ $t('Cancel') }}
            </Button>
            <SaveButton v-if="grown" :state="save.state.value" class="h-11">
                <!-- One span, so the button's flex gap does not eat the spaces around the total. -->
                <span
                    >{{ saveLabel[0]
                    }}<span class="tabular-nums" data-meal-total>{{
                        formatKcal(total, locale)
                    }}</span
                    >{{ saveLabel[1] }}</span
                >
            </SaveButton>
        </FormActions>
    </form>
</template>

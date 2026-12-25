<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { BookmarkPlus, ChevronDown, Ellipsis, Info, Trash2 } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';
import SavedFoodController from '@/actions/App/Modules/Nutrition/Http/Controllers/SavedFoodController';
import InputError from '@/components/InputError.vue';
import NutrientIcon from '@/components/nutrition/NutrientIcon.vue';
import type { Nutrient } from '@/components/nutrition/NutrientIcon.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { focusFirstError } from '@/lib/focusFirstError';
import {
    formatGrams,
    formatKcal,
    formatQuantity,
    parseDecimal,
    parseKcal,
} from '@/lib/nutrition';
import { formatScale } from '@/lib/portion';
import type { FoodDraft } from '@/types/nutrition';

type Field = keyof FoodDraft;

/**
 * One food of the meal form, as a card that folds. Folded, its header reads the name, the amount ("1 plate") and a
 * line of kcal, protein, carbs and fat; tapping it opens the fields: name and kcal, then quantity, unit, protein /
 * carbs / fat and the AI notes. Beside the header: a tag saying where the row came from ("AI" for an estimate,
 * "yours" for the user's own foods and history, none when typed by hand) and a "⋯" menu with Save to My foods and
 * Remove. A food with a name and kcal starts folded; a blank or half-filled one starts open, and any error opens it.
 * "Save to My foods" posts the row as one serving; its errors are shown in the row, beside the field they are about.
 * A low-confidence AI food carries a "Check this" badge, which also describes the name field.
 *
 * The fields carry no `required`: a folded row's inputs are hidden, and the browser cannot point at a hidden field.
 * The server checks them, and its errors open the row.
 *
 * A food with AI notes offers "Why these numbers" (closed at first): the portion assumed and one line per
 * number. Typing in the name or one of the numbers drops the notes, since they no longer explain the row (the tag
 * stays); a unit edit keeps them. Every keystroke in the row is reported as `edited`, so the meal form can take the
 * typed numbers as its new portion base.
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

// The fields the AI notes explain: typing in one of them drops the notes.
const NOTED: Field[] = [
    'name',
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

const details = [
    { field: 'quantity', label: 'Quantity', inputmode: 'decimal' },
    { field: 'unit', label: 'Unit', inputmode: undefined },
    { field: 'protein_g', label: 'Protein (g)', inputmode: 'decimal' },
    { field: 'carbs_g', label: 'Carbs (g)', inputmode: 'decimal' },
    { field: 'fat_g', label: 'Fat (g)', inputmode: 'decimal' },
    { field: 'sugar_g', label: 'Total sugar (g)', inputmode: 'decimal' },
    { field: 'added_sugar_g', label: 'Added sugar (g)', inputmode: 'decimal' },
    { field: 'fibre_g', label: 'Fibre (g)', inputmode: 'decimal' },
    { field: 'sodium_mg', label: 'Sodium (mg)', inputmode: 'numeric' },
] as const;

// The fields in three rows of their own: the amount, the main macros, then the other nutrients.
const groups = [
    { key: 'amount', cols: 'grid-cols-2', fields: details.slice(0, 2) },
    { key: 'macros', cols: 'grid-cols-3', fields: details.slice(2, 5) },
    {
        key: 'more',
        cols: 'grid-cols-2 sm:grid-cols-4',
        fields: details.slice(5),
    },
];

// Blank means "not known" for these, so their empty field shows a dash rather than reading as 0.
const OPTIONAL: Field[] = ['sugar_g', 'added_sugar_g', 'fibre_g', 'sodium_mg'];

// "Save to My foods" errors arrive on the saved food's field names.
const saveErrors = ref<Partial<Record<Field, string>>>({});
const saving = ref(false);

const error = (field: Field) => props.errors[field] ?? saveErrors.value[field];

const rowRoot = ref<HTMLElement | null>(null);
// Folded once it has a name and kcal; a blank row (from "+ Add a food") opens, ready to type in.
const open = ref(
    food.value.name.trim() === '' || food.value.kcal.trim() === '',
);
const anyError = computed(() =>
    (Object.keys(props.errors) as Field[])
        .concat(Object.keys(saveErrors.value) as Field[])
        .some((field) => error(field)),
);

watch(
    anyError,
    (has) => {
        if (has) {
            open.value = true;
        }
    },
    { immediate: true },
);

// The folded line: kcal, then protein, carbs and fat in whole grams, each with its colour; a blank number shows "–".
const summary = computed(() => {
    const kcal = parseKcal(food.value.kcal);
    const grams = (text: string) => {
        const value = parseDecimal(text);

        return value === null
            ? '–'
            : `${formatGrams(Math.round(value), locale.value)} g`;
    };

    return {
        kcal: kcal === null ? '–' : formatKcal(kcal, locale.value),
        macros: [
            {
                label: trans('Protein'),
                grams: grams(food.value.protein_g),
                nutrient: 'protein' as const,
            },
            {
                label: trans('Carbs'),
                grams: grams(food.value.carbs_g),
                nutrient: 'carbs' as const,
            },
            {
                label: trans('Fat'),
                grams: grams(food.value.fat_g),
                nutrient: 'fat' as const,
            },
        ],
    };
});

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

    const lines: { nutrient: Nutrient; term: string; text?: string | null }[] =
        [
            { nutrient: 'kcal', term: 'kcal', text: notes.kcal },
            {
                nutrient: 'protein',
                term: trans('Protein'),
                text: notes.protein,
            },
            { nutrient: 'carbs', term: trans('Carbs'), text: notes.carbs },
            { nutrient: 'fat', term: trans('Fat'), text: notes.fat },
            {
                nutrient: 'sugar',
                term: trans('Total sugar'),
                text: notes.sugar,
            },
            {
                nutrient: 'addedSugar',
                term: trans('Added sugar'),
                text: notes.addedSugar,
            },
            { nutrient: 'fibre', term: trans('Fibre'), text: notes.fibre },
            { nutrient: 'sodium', term: trans('Sodium'), text: notes.sodium },
        ];

    return lines.filter((line) => line.text);
});

const originTag = computed(() => {
    switch (food.value.origin) {
        case 'ai':
            return trans('AI');
        case 'yours':
            return trans('yours');
        default:
            return null;
    }
});

// The amount as shown under the name: the quantity in the user's locale and the unit, then the weight the AI assumed
// ("about 450 g", scaled with the portion), which is its suggestion and not a field; nothing while both are missing.
const amount = computed(() => {
    const quantity = parseDecimal(food.value.quantity);
    const notes = food.value.ai_reasoning;
    const grams =
        notes?.grams != null ? Math.round(notes.grams * notes.scale) : null;

    const parts = [
        quantity === null
            ? ''
            : [formatQuantity(quantity, locale.value), food.value.unit.trim()]
                  .filter(Boolean)
                  .join(' '),
        grams === null
            ? ''
            : trans('about :grams g', {
                  grams: formatGrams(grams, locale.value),
              }),
    ].filter(Boolean);

    return parts.length > 0 ? parts.join(' · ') : null;
});

const nameDescribedBy = computed(
    () =>
        [
            amount.value ? `${props.idPrefix}-amount` : '',
            originTag.value ? `${props.idPrefix}-origin` : '',
            props.lowConfidence ? `${props.idPrefix}-check` : '',
            error('name') ? `${props.idPrefix}-name-error` : '',
        ]
            .filter(Boolean)
            .join(' ') || undefined,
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
            sugar_g: food.value.sugar_g ?? '',
            added_sugar_g: food.value.added_sugar_g ?? '',
            fibre_g: food.value.fibre_g ?? '',
            sodium_mg: food.value.sodium_mg ?? '',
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
                    sugar_g: errors.sugar_g,
                    added_sugar_g: errors.added_sugar_g,
                    fibre_g: errors.fibre_g,
                    sodium_mg: errors.sodium_mg,
                };
                // A folded row opens on its error first (the watcher); the helper waits for that render.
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
        class="rounded-xl border bg-card"
        :data-food-row="index"
        :data-open="open ? '' : undefined"
    >
        <legend class="sr-only">{{ rowName }}</legend>

        <div class="flex items-start gap-1 p-1">
            <button
                type="button"
                class="flex min-h-11 min-w-0 flex-1 items-start gap-2 rounded-lg px-2 py-2 text-left outline-none focus-visible:ring-2 focus-visible:ring-ring"
                :aria-expanded="open"
                :aria-controls="`${idPrefix}-fields`"
                data-food-toggle
                @click="open = !open"
            >
                <span class="grid min-w-0 flex-1 gap-1">
                    <span class="font-medium break-words">{{ rowName }}</span>
                    <span
                        v-if="amount"
                        :id="`${idPrefix}-amount`"
                        class="truncate text-xs text-muted-foreground"
                        data-food-amount
                        >{{ amount }}</span
                    >
                    <span
                        class="flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-muted-foreground tabular-nums"
                        data-food-summary
                    >
                        <span class="font-medium text-foreground"
                            >{{ summary.kcal }} kcal</span
                        >
                        <span
                            v-for="macro in summary.macros"
                            :key="macro.label"
                            class="inline-flex items-center gap-1"
                            ><NutrientIcon :nutrient="macro.nutrient" />{{
                                macro.label
                            }}
                            {{ macro.grams }}</span
                        >
                    </span>
                </span>
                <ChevronDown
                    aria-hidden="true"
                    :class="[
                        'mt-0.5 size-4 shrink-0 text-muted-foreground transition-transform motion-reduce:transition-none',
                        open ? 'rotate-180' : '',
                    ]"
                />
            </button>
            <span
                v-if="originTag"
                :id="`${idPrefix}-origin`"
                class="mt-3 inline-flex shrink-0 items-center rounded-full bg-muted px-1.5 py-0.5 text-xs font-medium whitespace-nowrap text-muted-foreground ring-1 ring-border ring-inset"
                :data-food-origin="food.origin"
                >{{ originTag }}</span
            >
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-11 shrink-0"
                        :aria-label="$t('More for :food', { food: rowName })"
                        data-food-menu
                    >
                        <Ellipsis aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem
                        :disabled="saving"
                        data-save-to-my-foods
                        @select="saveToMyFoods"
                    >
                        <BookmarkPlus aria-hidden="true" />
                        {{ $t('Save to My foods') }}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        variant="destructive"
                        :disabled="!canRemove"
                        @select="emit('remove')"
                    >
                        <Trash2 aria-hidden="true" />
                        {{ $t('Remove') }}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>

        <p
            v-if="lowConfidence"
            :id="`${idPrefix}-check`"
            class="mx-3 mb-2 inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-amber-950 dark:bg-amber-400/20 dark:text-amber-100"
            data-low-confidence
        >
            {{ $t('Check this') }}
        </p>

        <div
            v-show="open"
            :id="`${idPrefix}-fields`"
            class="space-y-3 border-t p-3"
            data-food-fields
        >
            <div class="flex items-start gap-2">
                <div class="grid min-w-0 flex-1 content-start gap-1">
                    <Label :for="`${idPrefix}-name`" class="text-xs">{{
                        $t('Name')
                    }}</Label>
                    <Input
                        :id="`${idPrefix}-name`"
                        v-model="food.name"
                        maxlength="120"
                        autocomplete="off"
                        class="h-11"
                        :aria-invalid="error('name') ? 'true' : undefined"
                        :aria-describedby="nameDescribedBy"
                        aria-required="true"
                        @input="onEdited('name')"
                    />
                    <InputError
                        :id="`${idPrefix}-name-error`"
                        :message="error('name')"
                    />
                </div>
                <div class="grid w-26 shrink-0 content-start gap-1">
                    <Label :for="`${idPrefix}-kcal`" class="text-xs"
                        >kcal</Label
                    >
                    <Input
                        :id="`${idPrefix}-kcal`"
                        v-model="food.kcal"
                        inputmode="numeric"
                        autocomplete="off"
                        class="h-11 text-right tabular-nums"
                        :aria-invalid="error('kcal') ? 'true' : undefined"
                        :aria-describedby="
                            error('kcal') ? `${idPrefix}-kcal-error` : undefined
                        "
                        aria-required="true"
                        @input="onEdited('kcal')"
                    />
                    <InputError
                        :id="`${idPrefix}-kcal-error`"
                        :message="error('kcal')"
                    />
                </div>
            </div>

            <div
                v-for="group in groups"
                :key="group.key"
                :class="['grid gap-2', group.cols]"
                :data-food-group="group.key"
            >
                <div
                    v-for="detail in group.fields"
                    :key="detail.field"
                    class="grid content-start gap-1"
                >
                    <Label
                        :for="`${idPrefix}-${detail.field}`"
                        class="text-xs"
                        >{{ $t(detail.label) }}</Label
                    >
                    <Input
                        :id="`${idPrefix}-${detail.field}`"
                        v-model="food[detail.field]"
                        :inputmode="detail.inputmode"
                        :maxlength="detail.field === 'unit' ? 20 : undefined"
                        :placeholder="
                            OPTIONAL.includes(detail.field) ? '—' : undefined
                        "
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
                    class="space-y-3 rounded-lg border p-3 text-sm"
                    data-why
                >
                    <p v-if="food.ai_reasoning.portion" class="font-medium">
                        {{
                            $t('Portion: :portion', {
                                portion: food.ai_reasoning.portion,
                            })
                        }}
                    </p>
                    <!-- One block per number: icon and name as the heading, the line in muted text under it. -->
                    <dl v-if="whyLines.length > 0" class="divide-y">
                        <div
                            v-for="line in whyLines"
                            :key="line.term"
                            class="grid gap-1 py-2.5 first:pt-0 last:pb-0"
                        >
                            <dt class="flex items-center gap-2 font-medium">
                                <NutrientIcon
                                    :nutrient="line.nutrient"
                                    class="size-4"
                                />{{ line.term }}
                            </dt>
                            <dd
                                class="pl-6 leading-relaxed text-muted-foreground"
                            >
                                {{ line.text }}
                            </dd>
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
        </div>
    </fieldset>
</template>

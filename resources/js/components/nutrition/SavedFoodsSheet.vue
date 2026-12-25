<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import { ChevronDown, Trash2 } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, ref } from 'vue';
import SavedFoodController from '@/actions/App/Modules/Nutrition/Http/Controllers/SavedFoodController';
import FormActions from '@/components/FormActions.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import VehicleSheet from '@/components/vehicles/VehicleSheet.vue';
import { useConfirm } from '@/composables/useConfirm';
import { focusFirstError } from '@/lib/focusFirstError';
import { formatKcal, formatQuantity } from '@/lib/nutrition';
import type { SavedFood } from '@/types/nutrition';

/**
 * "My foods" in a sheet: each saved food with edit in place and remove (confirmed), and a form to add one.
 * Kcal and macros are for one serving.
 */
defineProps<{ savedFoods: SavedFood[] }>();
const open = defineModel<boolean>('open', { required: true });

const page = usePage();
const locale = computed(() => page.props.locale as string);
const { confirm } = useConfirm();

const FIELDS = [
    { key: 'name', label: 'Name', inputmode: undefined, wide: true },
    { key: 'serving_quantity', label: 'Serving size', inputmode: 'decimal' },
    { key: 'serving_unit', label: 'Unit', inputmode: undefined },
    { key: 'kcal', label: 'Calories (kcal)', inputmode: 'numeric' },
    { key: 'protein_g', label: 'Protein (g)', inputmode: 'decimal' },
    { key: 'carbs_g', label: 'Carbs (g)', inputmode: 'decimal' },
    { key: 'fat_g', label: 'Fat (g)', inputmode: 'decimal' },
] as const;

// Blank means "not known" for these, so they sit behind a toggle and an empty field shows a dash.
const EXTRA_FIELDS = [
    { key: 'sugar_g', label: 'Total sugar (g)', inputmode: 'decimal' },
    { key: 'added_sugar_g', label: 'Added sugar (g)', inputmode: 'decimal' },
    { key: 'fibre_g', label: 'Fibre (g)', inputmode: 'decimal' },
    { key: 'sodium_mg', label: 'Sodium (mg)', inputmode: 'numeric' },
] as const;

const MAX_LENGTH: Record<string, number> = { name: 120, serving_unit: 20 };

const blank = () => ({
    name: '',
    serving_quantity: '1',
    serving_unit: '',
    kcal: '',
    protein_g: '',
    carbs_g: '',
    fat_g: '',
    sugar_g: '',
    added_sugar_g: '',
    fibre_g: '',
    sodium_mg: '',
});

const adding = useForm(blank());
const editing = useForm(blank());
const editingId = ref<number | null>(null);
const addForm = ref<HTMLElement | null>(null);

// "More nutrients" is closed by default; it opens for a food that has some, or when one of them has an error.
const addMore = ref(false);
const editMore = ref(false);
const hasExtraError = (form: { errors: Record<string, string | undefined> }) =>
    EXTRA_FIELDS.some((field) => form.errors[field.key]);
const showAddMore = computed(() => addMore.value || hasExtraError(adding));
const showEditMore = computed(() => editMore.value || hasExtraError(editing));

const known = (value: number | null) => (value === null ? '' : String(value));

function serving(food: SavedFood): string {
    const size = [
        formatQuantity(food.servingQuantity, locale.value),
        food.servingUnit,
    ]
        .filter(Boolean)
        .join(' ');

    return `${size} · ${formatKcal(food.kcal, locale.value)} kcal`;
}

async function startEdit(food: SavedFood) {
    editing.defaults({
        name: food.name,
        serving_quantity: String(food.servingQuantity),
        serving_unit: food.servingUnit ?? '',
        kcal: String(food.kcal),
        protein_g: String(food.proteinG),
        carbs_g: String(food.carbsG),
        fat_g: String(food.fatG),
        sugar_g: known(food.sugarG),
        added_sugar_g: known(food.addedSugarG),
        fibre_g: known(food.fibreG),
        sodium_mg: known(food.sodiumMg),
    });
    editing.reset();
    editing.clearErrors();
    editMore.value = [
        food.sugarG,
        food.addedSugarG,
        food.fibreG,
        food.sodiumMg,
    ].some((value) => value !== null);
    editingId.value = food.id;
    await nextTick();
    document.getElementById(`saved-edit-${food.id}-name`)?.focus();
}

function saveEdit() {
    if (editingId.value === null) {
        return;
    }

    editing.submit(SavedFoodController.update(editingId.value), {
        preserveScroll: true,
        onSuccess: () => (editingId.value = null),
        onError: () =>
            void focusFirstError(
                document.getElementById(`saved-edit-${editingId.value}-form`),
            ),
    });
}

function add() {
    adding.submit(SavedFoodController.store(), {
        preserveScroll: true,
        onSuccess: () => {
            adding.reset();
            addMore.value = false;
        },
        onError: () => void focusFirstError(addForm.value),
    });
}

async function remove(food: SavedFood) {
    const ok = await confirm({
        title: trans('Remove :name from My foods?', { name: food.name }),
        text: trans('Meals already logged keep it.'),
        confirmText: trans('Remove'),
        cancelText: trans('Cancel'),
        danger: true,
    });

    if (ok) {
        router.delete(SavedFoodController.destroy.url(food.id), {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <VehicleSheet
        v-model:open="open"
        :title="trans('My foods')"
        :description="
            trans(
                'Foods you eat often, one serving each, ready to add to a meal.',
            )
        "
    >
        <div class="space-y-6">
            <ul v-if="savedFoods.length > 0" class="divide-y rounded-xl border">
                <li v-for="food in savedFoods" :key="food.id" class="p-2 pl-3">
                    <form
                        v-if="editingId === food.id"
                        :id="`saved-edit-${food.id}-form`"
                        class="grid grid-cols-2 gap-2 py-1 sm:grid-cols-3"
                        @submit.prevent="saveEdit"
                    >
                        <div
                            v-for="field in FIELDS"
                            :key="field.key"
                            :class="[
                                'grid content-start gap-1',
                                'wide' in field && 'col-span-2 sm:col-span-3',
                            ]"
                        >
                            <Label
                                :for="`saved-edit-${food.id}-${field.key}`"
                                class="text-xs"
                                >{{ $t(field.label) }}</Label
                            >
                            <Input
                                :id="`saved-edit-${food.id}-${field.key}`"
                                v-model="editing[field.key]"
                                :inputmode="field.inputmode"
                                :maxlength="MAX_LENGTH[field.key]"
                                autocomplete="off"
                                class="h-11"
                                :required="
                                    field.key === 'name' || field.key === 'kcal'
                                "
                                :aria-invalid="
                                    editing.errors[field.key]
                                        ? 'true'
                                        : undefined
                                "
                                :aria-describedby="
                                    editing.errors[field.key]
                                        ? `saved-edit-${food.id}-${field.key}-error`
                                        : undefined
                                "
                            />
                            <InputError
                                :id="`saved-edit-${food.id}-${field.key}-error`"
                                :message="editing.errors[field.key]"
                            />
                        </div>
                        <div class="col-span-2 sm:col-span-3">
                            <Button
                                type="button"
                                variant="ghost"
                                class="h-11 px-3"
                                :aria-expanded="showEditMore"
                                :aria-controls="`saved-edit-${food.id}-more`"
                                @click="editMore = !editMore"
                            >
                                <ChevronDown
                                    aria-hidden="true"
                                    :class="{ 'rotate-180': showEditMore }"
                                />
                                {{ $t('More nutrients') }}
                            </Button>
                        </div>
                        <div
                            v-show="showEditMore"
                            :id="`saved-edit-${food.id}-more`"
                            class="col-span-2 grid grid-cols-2 gap-2 sm:col-span-3 sm:grid-cols-4"
                        >
                            <div
                                v-for="field in EXTRA_FIELDS"
                                :key="field.key"
                                class="grid content-start gap-1"
                            >
                                <Label
                                    :for="`saved-edit-${food.id}-${field.key}`"
                                    class="text-xs"
                                    >{{ $t(field.label) }}</Label
                                >
                                <Input
                                    :id="`saved-edit-${food.id}-${field.key}`"
                                    v-model="editing[field.key]"
                                    :inputmode="field.inputmode"
                                    placeholder="—"
                                    autocomplete="off"
                                    class="h-11"
                                    :aria-invalid="
                                        editing.errors[field.key]
                                            ? 'true'
                                            : undefined
                                    "
                                    :aria-describedby="
                                        editing.errors[field.key]
                                            ? `saved-edit-${food.id}-${field.key}-error`
                                            : undefined
                                    "
                                />
                                <InputError
                                    :id="`saved-edit-${food.id}-${field.key}-error`"
                                    :message="editing.errors[field.key]"
                                />
                            </div>
                        </div>
                        <FormActions class="col-span-2 sm:col-span-3">
                            <Button
                                type="button"
                                variant="ghost"
                                class="h-11"
                                @click="editingId = null"
                            >
                                {{ $t('Cancel') }}
                            </Button>
                            <Button
                                type="submit"
                                class="h-11"
                                :disabled="editing.processing"
                            >
                                {{ $t('Save') }}
                            </Button>
                        </FormActions>
                    </form>

                    <div v-else class="flex items-center gap-2">
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium">{{ food.name }}</p>
                            <p class="text-sm text-muted-foreground">
                                {{ serving(food) }}
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            class="h-11"
                            :aria-label="$t('Edit :name', { name: food.name })"
                            @click="startEdit(food)"
                        >
                            {{ $t('Edit') }}
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="size-11"
                            :aria-label="
                                $t('Remove :food', { food: food.name })
                            "
                            @click="remove(food)"
                        >
                            <Trash2 />
                        </Button>
                    </div>
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">
                {{ $t('No foods saved yet. Save one here or from a meal.') }}
            </p>

            <section aria-labelledby="saved-add-title" class="space-y-3">
                <h3 id="saved-add-title" class="font-semibold">
                    {{ $t('Add a food') }}
                </h3>
                <form
                    ref="addForm"
                    class="grid grid-cols-2 gap-2 sm:grid-cols-3"
                    @submit.prevent="add"
                >
                    <div
                        v-for="field in FIELDS"
                        :key="field.key"
                        :class="[
                            'grid content-start gap-1',
                            'wide' in field && 'col-span-2 sm:col-span-3',
                        ]"
                    >
                        <Label
                            :for="`saved-add-${field.key}`"
                            class="text-xs"
                            >{{ $t(field.label) }}</Label
                        >
                        <Input
                            :id="`saved-add-${field.key}`"
                            v-model="adding[field.key]"
                            :inputmode="field.inputmode"
                            :maxlength="MAX_LENGTH[field.key]"
                            autocomplete="off"
                            class="h-11"
                            :required="
                                field.key === 'name' || field.key === 'kcal'
                            "
                            :aria-invalid="
                                adding.errors[field.key] ? 'true' : undefined
                            "
                            :aria-describedby="
                                adding.errors[field.key]
                                    ? `saved-add-${field.key}-error`
                                    : undefined
                            "
                        />
                        <InputError
                            :id="`saved-add-${field.key}-error`"
                            :message="adding.errors[field.key]"
                        />
                    </div>
                    <div class="col-span-2 sm:col-span-3">
                        <Button
                            type="button"
                            variant="ghost"
                            class="h-11 px-3"
                            :aria-expanded="showAddMore"
                            aria-controls="saved-add-more"
                            @click="addMore = !addMore"
                        >
                            <ChevronDown
                                aria-hidden="true"
                                :class="{ 'rotate-180': showAddMore }"
                            />
                            {{ $t('More nutrients') }}
                        </Button>
                    </div>
                    <div
                        v-show="showAddMore"
                        id="saved-add-more"
                        class="col-span-2 grid grid-cols-2 gap-2 sm:col-span-3 sm:grid-cols-4"
                    >
                        <div
                            v-for="field in EXTRA_FIELDS"
                            :key="field.key"
                            class="grid content-start gap-1"
                        >
                            <Label
                                :for="`saved-add-${field.key}`"
                                class="text-xs"
                                >{{ $t(field.label) }}</Label
                            >
                            <Input
                                :id="`saved-add-${field.key}`"
                                v-model="adding[field.key]"
                                :inputmode="field.inputmode"
                                placeholder="—"
                                autocomplete="off"
                                class="h-11"
                                :aria-invalid="
                                    adding.errors[field.key]
                                        ? 'true'
                                        : undefined
                                "
                                :aria-describedby="
                                    adding.errors[field.key]
                                        ? `saved-add-${field.key}-error`
                                        : undefined
                                "
                            />
                            <InputError
                                :id="`saved-add-${field.key}-error`"
                                :message="adding.errors[field.key]"
                            />
                        </div>
                    </div>
                    <FormActions class="col-span-2 sm:col-span-3">
                        <Button
                            type="submit"
                            variant="outline"
                            class="h-11"
                            :disabled="adding.processing"
                        >
                            {{ $t('Add to My foods') }}
                        </Button>
                    </FormActions>
                </form>
            </section>
        </div>
    </VehicleSheet>
</template>

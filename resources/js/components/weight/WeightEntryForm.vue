<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Minus, Plus } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import WeightEntryController from '@/actions/App/Modules/Weight/Http/Controllers/WeightEntryController';
import FormActions from '@/components/FormActions.vue';
import InputError from '@/components/InputError.vue';
import SaveButton from '@/components/SaveButton.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useSaveState } from '@/composables/useSaveState';
import { focusFirstError } from '@/lib/focusFirstError';
import {
    formText,
    optimisticWeightProps,
    parseDecimal,
} from '@/lib/weightOptimistic';
import type { WeightPageProps } from '@/lib/weightOptimistic';
import type { WeightEntry } from '@/types/weight';

const props = defineProps<{
    /** The user's today (Y-m-d): default and upper bound of the date. */
    today: string;
    /** Present when editing; absent when logging a new weight. */
    entry?: WeightEntry;
    /** Prefix that keeps element ids unique when two forms are on the page. */
    idPrefix: string;
    /** Latest logged weight: the steppers start from it when the field is empty. */
    latestKg?: number | null;
}>();

const emit = defineEmits<{ saved: [measuredOn: string] }>();

// Weight and date are controlled (steppers, optimistic save); body fat and note stay plain form fields.
const weight = ref(props.entry ? String(props.entry.weightKg) : '');
const date = ref(props.entry?.measuredOn ?? props.today);

// Hick's law: only weight + Save by default; the date (defaults to today), body fat and note sit behind "More".
const showMore = ref(
    Boolean(props.entry?.bodyFatPct != null || props.entry?.note),
);
const hiddenFields = ['measured_on', 'body_fat_pct', 'note'];

const save = useSaveState();
let submittedDate = date.value;

const formAttrs = props.entry
    ? WeightEntryController.update.form(props.entry.id)
    : WeightEntryController.store.form();

const stepStart = () => props.latestKg ?? props.entry?.weightKg ?? null;

/** -0.1 / +0.1 kg; an empty field is first filled with the latest weight. */
function step(delta: number) {
    const current = parseDecimal(weight.value);

    if (current === null) {
        const start = stepStart();

        if (start !== null) {
            weight.value = String(start);
        }

        return;
    }

    const next = Math.min(400, Math.max(20, current + delta));
    weight.value = String(Math.round(next * 100) / 100);
}

// Optimistic page props for the Form below. The Form's :options also set async: false: Inertia 3 makes optimistic
// visits async by default, and then a range click made while the save is in flight could be replaced by the save's
// redirect back. A normal (sync) visit is superseded by the later one instead.
function optimistic(
    pageProps: Record<string, unknown>,
    data: Record<string, unknown>,
) {
    submittedDate = formText(data.measured_on);

    return optimisticWeightProps(
        pageProps as unknown as WeightPageProps,
        data,
        props.entry?.id ?? null,
    );
}

function onSuccess() {
    save.succeed();

    if (!props.entry) {
        weight.value = '';
        date.value = props.today;
    }

    emit('saved', submittedDate);
}

// A hidden invalid date (empty, after today, malformed) would block the submit without a visible message, so
// collapsing "More" with one restores today.
function toggleMore() {
    showMore.value = !showMore.value;

    const input = document.getElementById(
        `${props.idPrefix}-date`,
    ) as HTMLInputElement | null;

    if (!showMore.value && input && !input.checkValidity()) {
        date.value = props.today;
    }
}

// A refused hidden field (e.g. the date) opens "More", so its error is never out of sight.
function onError(errors: Record<string, string>) {
    if (hiddenFields.some((field) => field in errors)) {
        showMore.value = true;
    }

    void focusFirstError(
        document.getElementById(`${props.idPrefix}-weight`)?.closest('form'),
    );
}

function onNetworkError() {
    toast.error(trans('Could not save. Check your connection and try again.'));
}
</script>

<template>
    <Form
        v-bind="formAttrs"
        :options="{ preserveScroll: true, async: false }"
        :optimistic="optimistic"
        :reset-on-success="entry ? false : ['body_fat_pct', 'note']"
        class="space-y-4"
        v-slot="{ errors }"
        @start="save.start"
        @success="onSuccess"
        @error="onError"
        @finish="save.finish"
        @network-error="onNetworkError"
    >
        <div class="grid gap-2">
            <Label :for="`${idPrefix}-weight`">{{ $t('Weight (kg)') }}</Label>
            <div class="flex items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    class="size-11 shrink-0"
                    :aria-label="$t('Decrease weight by 0.1 kg')"
                    :aria-controls="`${idPrefix}-weight`"
                    :disabled="weight === '' && stepStart() === null"
                    data-stepper="down"
                    @click="step(-0.1)"
                >
                    <Minus />
                </Button>
                <Input
                    :id="`${idPrefix}-weight`"
                    v-model="weight"
                    name="weight_kg"
                    inputmode="decimal"
                    autocomplete="off"
                    class="h-11 text-center text-lg"
                    required
                    :aria-invalid="errors.weight_kg ? 'true' : undefined"
                    :aria-describedby="
                        errors.weight_kg
                            ? `${idPrefix}-weight-error`
                            : undefined
                    "
                />
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    class="size-11 shrink-0"
                    :aria-label="$t('Increase weight by 0.1 kg')"
                    :aria-controls="`${idPrefix}-weight`"
                    :disabled="weight === '' && stepStart() === null"
                    data-stepper="up"
                    @click="step(0.1)"
                >
                    <Plus />
                </Button>
            </div>
            <InputError
                :id="`${idPrefix}-weight-error`"
                :message="errors.weight_kg"
            />
        </div>

        <Button
            type="button"
            variant="ghost"
            class="h-11 px-3"
            :aria-expanded="showMore"
            :aria-controls="`${idPrefix}-more`"
            @click="toggleMore"
        >
            {{ showMore ? $t('Less') : $t('More') }}
        </Button>

        <div
            v-show="showMore"
            :id="`${idPrefix}-more`"
            class="grid gap-4 sm:grid-cols-2"
        >
            <div class="grid gap-2">
                <Label :for="`${idPrefix}-date`">{{ $t('Date') }}</Label>
                <Input
                    :id="`${idPrefix}-date`"
                    v-model="date"
                    name="measured_on"
                    type="date"
                    class="h-11"
                    :max="today"
                    required
                    :aria-invalid="errors.measured_on ? 'true' : undefined"
                    :aria-describedby="
                        errors.measured_on
                            ? `${idPrefix}-date-error`
                            : undefined
                    "
                />
                <InputError
                    :id="`${idPrefix}-date-error`"
                    :message="errors.measured_on"
                />
            </div>

            <div class="grid gap-2">
                <Label :for="`${idPrefix}-fat`">{{ $t('Body fat (%)') }}</Label>
                <Input
                    :id="`${idPrefix}-fat`"
                    name="body_fat_pct"
                    inputmode="decimal"
                    autocomplete="off"
                    class="h-11"
                    :default-value="entry?.bodyFatPct ?? ''"
                    :aria-invalid="errors.body_fat_pct ? 'true' : undefined"
                    :aria-describedby="
                        errors.body_fat_pct
                            ? `${idPrefix}-fat-error`
                            : undefined
                    "
                />
                <InputError
                    :id="`${idPrefix}-fat-error`"
                    :message="errors.body_fat_pct"
                />
            </div>

            <div class="grid gap-2 sm:col-span-2">
                <Label :for="`${idPrefix}-note`">{{ $t('Note') }}</Label>
                <Input
                    :id="`${idPrefix}-note`"
                    name="note"
                    maxlength="255"
                    class="h-11"
                    :default-value="entry?.note ?? ''"
                    :aria-invalid="errors.note ? 'true' : undefined"
                    :aria-describedby="
                        errors.note ? `${idPrefix}-note-error` : undefined
                    "
                />
                <InputError
                    :id="`${idPrefix}-note-error`"
                    :message="errors.note"
                />
            </div>
        </div>

        <FormActions>
            <SaveButton :state="save.state.value" class="h-11" />
        </FormActions>
    </Form>
</template>

<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import BodyMeasurementController from '@/actions/App/Modules/Weight/Http/Controllers/BodyMeasurementController';
import FormActions from '@/components/FormActions.vue';
import InputError from '@/components/InputError.vue';
import SaveButton from '@/components/SaveButton.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useSaveState } from '@/composables/useSaveState';
import { focusFirstError } from '@/lib/focusFirstError';
import {
    PRIMARY_SITES,
    SITES,
    siteCm,
    siteField,
    siteLabel,
} from '@/lib/measurements';
import type { BodyMeasurement, MeasurementSite } from '@/types/weight';

const props = defineProps<{
    /** The user's today (Y-m-d): default and upper bound of the date. */
    today: string;
    /** Present when editing; absent when logging new measurements. */
    entry?: BodyMeasurement;
    /** Prefix that keeps element ids unique when two forms are on the page. */
    idPrefix: string;
}>();

const emit = defineEmits<{ saved: [] }>();

const moreSites = SITES.filter((site) => !PRIMARY_SITES.includes(site));
const hiddenFields = [...moreSites.map(siteField), 'measured_on', 'note'];

const entryValue = (site: MeasurementSite): string => {
    const value = props.entry ? siteCm(props.entry, site) : null;

    return value == null ? '' : Number(value).toFixed(1);
};

// "More sites" starts open when editing a row that uses it.
const showMore = ref(
    Boolean(
        props.entry &&
        (moreSites.some((site) => entryValue(site) !== '') || props.entry.note),
    ),
);
const save = useSaveState();

const formAttrs = props.entry
    ? BodyMeasurementController.update.form(props.entry.id)
    : BodyMeasurementController.store.form();

// A hidden invalid date (empty or after today) would block the submit without a visible message, so collapsing
// "More sites" with one restores the default.
function toggleMore() {
    showMore.value = !showMore.value;

    const input = document.getElementById(
        `${props.idPrefix}-date`,
    ) as HTMLInputElement | null;

    if (!showMore.value && input && !input.checkValidity()) {
        input.value = props.entry?.measuredOn ?? props.today;
    }
}

function onSuccess() {
    save.succeed();
    emit('saved');
}

// A refused field behind "More sites" opens it, so its error is never out of sight.
function onError(errors: Record<string, string>) {
    if (hiddenFields.some((field) => field in errors)) {
        showMore.value = true;
    }

    void focusFirstError(
        document.getElementById(`${props.idPrefix}-waist`)?.closest('form'),
    );
}

function onNetworkError() {
    toast.error(trans('Could not save. Check your connection and try again.'));
}
</script>

<template>
    <Form
        v-bind="formAttrs"
        :options="{ preserveScroll: true }"
        :reset-on-success="entry ? false : true"
        class="space-y-4"
        v-slot="{ errors }"
        @start="save.start"
        @success="onSuccess"
        @error="onError"
        @finish="save.finish"
        @network-error="onNetworkError"
    >
        <div class="grid grid-cols-2 gap-4">
            <div
                v-for="site in PRIMARY_SITES"
                :key="site"
                class="grid min-w-0 content-start gap-2"
            >
                <Label :for="`${idPrefix}-${site}`">
                    {{ $t(siteLabel(site)) }} (cm)
                </Label>
                <Input
                    :id="`${idPrefix}-${site}`"
                    :name="siteField(site)"
                    inputmode="decimal"
                    autocomplete="off"
                    class="h-11"
                    :default-value="entryValue(site)"
                    :aria-invalid="errors[siteField(site)] ? 'true' : undefined"
                    :aria-describedby="
                        errors[siteField(site)]
                            ? `${idPrefix}-${site}-error`
                            : undefined
                    "
                />
                <InputError
                    :id="`${idPrefix}-${site}-error`"
                    :message="errors[siteField(site)]"
                />
            </div>
        </div>

        <button
            type="button"
            class="inline-flex min-h-11 items-center gap-2 rounded-lg px-3 text-sm font-medium outline-none hover:bg-accent/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
            :aria-expanded="showMore"
            :aria-controls="`${idPrefix}-more`"
            @click="toggleMore"
        >
            {{ $t('More sites') }}
            <ChevronDown
                class="size-4 transition-transform"
                :class="showMore && 'rotate-180'"
                aria-hidden="true"
            />
        </button>

        <div
            v-show="showMore"
            :id="`${idPrefix}-more`"
            class="grid gap-4 sm:grid-cols-2"
        >
            <div
                v-for="site in moreSites"
                :key="site"
                class="grid min-w-0 content-start gap-2"
            >
                <Label :for="`${idPrefix}-${site}`">
                    {{ $t(siteLabel(site)) }} (cm)
                </Label>
                <Input
                    :id="`${idPrefix}-${site}`"
                    :name="siteField(site)"
                    inputmode="decimal"
                    autocomplete="off"
                    class="h-11"
                    :default-value="entryValue(site)"
                    :aria-invalid="errors[siteField(site)] ? 'true' : undefined"
                    :aria-describedby="
                        errors[siteField(site)]
                            ? `${idPrefix}-${site}-error`
                            : undefined
                    "
                />
                <InputError
                    :id="`${idPrefix}-${site}-error`"
                    :message="errors[siteField(site)]"
                />
            </div>

            <div class="grid min-w-0 content-start gap-2">
                <Label :for="`${idPrefix}-date`">{{ $t('Date') }}</Label>
                <Input
                    :id="`${idPrefix}-date`"
                    name="measured_on"
                    type="date"
                    class="h-11"
                    :default-value="entry?.measuredOn ?? today"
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

            <div class="grid min-w-0 content-start gap-2 sm:col-span-2">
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

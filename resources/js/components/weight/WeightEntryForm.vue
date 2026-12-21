<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref } from 'vue';
import WeightEntryController from '@/actions/App/Modules/Weight/Http/Controllers/WeightEntryController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { WeightEntry } from '@/types/weight';

const props = defineProps<{
    /** The user's today (Y-m-d): default and upper bound of the date. */
    today: string;
    /** Present when editing; absent when logging a new weight. */
    entry?: WeightEntry;
    /** Prefix that keeps element ids unique when two forms are on the page. */
    idPrefix: string;
}>();

const emit = defineEmits<{ saved: [] }>();

const showMore = ref(
    Boolean(props.entry?.bodyFatPct != null || props.entry?.note),
);

const formAttrs = props.entry
    ? WeightEntryController.update.form(props.entry.id)
    : WeightEntryController.store.form();
</script>

<template>
    <Form
        v-bind="formAttrs"
        :options="{ preserveScroll: true }"
        :reset-on-success="!entry"
        class="space-y-4"
        v-slot="{ errors, processing }"
        @success="emit('saved')"
    >
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="grid gap-2">
                <Label :for="`${idPrefix}-weight`">{{
                    $t('Weight (kg)')
                }}</Label>
                <Input
                    :id="`${idPrefix}-weight`"
                    name="weight_kg"
                    inputmode="decimal"
                    autocomplete="off"
                    class="h-11"
                    :default-value="entry?.weightKg"
                    required
                />
                <InputError :message="errors.weight_kg" />
            </div>

            <div class="grid gap-2">
                <Label :for="`${idPrefix}-date`">{{ $t('Date') }}</Label>
                <Input
                    :id="`${idPrefix}-date`"
                    name="measured_on"
                    type="date"
                    class="h-11"
                    :max="today"
                    :default-value="entry?.measuredOn ?? today"
                    required
                />
                <InputError :message="errors.measured_on" />
            </div>
        </div>

        <Button
            type="button"
            variant="ghost"
            class="h-11 px-3"
            :aria-expanded="showMore"
            :aria-controls="`${idPrefix}-more`"
            @click="showMore = !showMore"
        >
            {{ showMore ? $t('Less') : $t('More') }}
        </Button>

        <div v-show="showMore" :id="`${idPrefix}-more`" class="space-y-4">
            <div class="grid gap-2">
                <Label :for="`${idPrefix}-fat`">{{ $t('Body fat (%)') }}</Label>
                <Input
                    :id="`${idPrefix}-fat`"
                    name="body_fat_pct"
                    inputmode="decimal"
                    autocomplete="off"
                    class="h-11"
                    :default-value="entry?.bodyFatPct ?? ''"
                />
                <InputError :message="errors.body_fat_pct" />
            </div>

            <div class="grid gap-2">
                <Label :for="`${idPrefix}-note`">{{ $t('Note') }}</Label>
                <Input
                    :id="`${idPrefix}-note`"
                    name="note"
                    maxlength="255"
                    class="h-11"
                    :default-value="entry?.note ?? ''"
                />
                <InputError :message="errors.note" />
            </div>
        </div>

        <Button
            type="submit"
            class="h-11 w-full sm:w-auto"
            :disabled="processing"
        >
            <Spinner v-if="processing" />
            {{ $t('Save') }}
        </Button>
    </Form>
</template>

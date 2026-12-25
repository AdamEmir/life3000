<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * The optional nutrients of a saved food (sugar, added sugar, fibre, sodium) behind a "More nutrients" toggle, as
 * two cells of the parent form's grid. Blank means "not known", so an empty field shows a dash. The fields show
 * while the toggle is open, or when one of them has an error.
 */
type ExtraField = 'sugar_g' | 'added_sugar_g' | 'fibre_g' | 'sodium_mg';

const props = defineProps<{
    /** Keeps element ids unique per form ("saved-add", "saved-edit-3"). */
    idPrefix: string;
    /** The parent's Inertia form: the fields are typed into it in place. */
    form: Record<ExtraField, string> & {
        errors: Record<string, string | undefined>;
    };
}>();

const open = defineModel<boolean>('open', { required: true });

const FIELDS = [
    { key: 'sugar_g', label: 'Total sugar (g)', inputmode: 'decimal' },
    { key: 'added_sugar_g', label: 'Added sugar (g)', inputmode: 'decimal' },
    { key: 'fibre_g', label: 'Fibre (g)', inputmode: 'decimal' },
    { key: 'sodium_mg', label: 'Sodium (mg)', inputmode: 'numeric' },
] as const;

const shown = computed(
    () => open.value || FIELDS.some((field) => props.form.errors[field.key]),
);
</script>

<template>
    <div class="col-span-2 sm:col-span-3">
        <Button
            type="button"
            variant="ghost"
            class="h-11 px-3"
            :aria-expanded="shown"
            :aria-controls="`${idPrefix}-more`"
            @click="open = !open"
        >
            <ChevronDown aria-hidden="true" :class="{ 'rotate-180': shown }" />
            {{ $t('More nutrients') }}
        </Button>
    </div>
    <div
        v-show="shown"
        :id="`${idPrefix}-more`"
        class="col-span-2 grid grid-cols-2 gap-2 sm:col-span-3 sm:grid-cols-4"
    >
        <div
            v-for="field in FIELDS"
            :key="field.key"
            class="grid content-start gap-1"
        >
            <Label :for="`${idPrefix}-${field.key}`" class="text-xs">{{
                $t(field.label)
            }}</Label>
            <Input
                :id="`${idPrefix}-${field.key}`"
                v-model="form[field.key]"
                :inputmode="field.inputmode"
                placeholder="—"
                autocomplete="off"
                class="h-11"
                :aria-invalid="form.errors[field.key] ? 'true' : undefined"
                :aria-describedby="
                    form.errors[field.key]
                        ? `${idPrefix}-${field.key}-error`
                        : undefined
                "
            />
            <InputError
                :id="`${idPrefix}-${field.key}-error`"
                :message="form.errors[field.key]"
            />
        </div>
    </div>
</template>

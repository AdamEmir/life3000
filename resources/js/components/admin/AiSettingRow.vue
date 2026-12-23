<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, update } from '@/routes/admin/ai/settings';

export type AiSetting = {
    key: string;
    value: boolean | number | string | null;
    source: 'here' | 'env';
    envValue: boolean | number | string | null;
};

/**
 * One AI setting as its own small form: a control, where the value comes from, Save, and (when it is saved here)
 * "Use .env value". The timeout is shown in seconds and stored in milliseconds.
 */
const props = defineProps<{
    setting: AiSetting;
    label: string;
    kind: 'switch' | 'effort' | 'seconds' | 'integer' | 'decimal' | 'text';
    efforts?: string[];
}>();

const id = computed(() => `ai-${props.setting.key.replace('.', '-')}`);

function toDraft(value: AiSetting['value']): boolean | number | string {
    if (props.kind === 'seconds' && typeof value === 'number') {
        return value / 1000;
    }

    return value ?? '';
}

const form = useForm({
    key: props.setting.key,
    value: toDraft(props.setting.value),
});

// A saved value (or a restored .env value) comes back as a new prop; show it in the control.
watch(
    () => props.setting,
    (setting) => {
        form.value = toDraft(setting.value);
    },
);

function shownEnv(value: AiSetting['value']): string {
    if (typeof value === 'boolean') {
        return value ? 'On' : 'Off';
    }

    if (value === null || value === '') {
        return 'Model default';
    }

    return String(
        props.kind === 'seconds' && typeof value === 'number'
            ? value / 1000
            : value,
    );
}

function save(): void {
    form.transform((data) => ({
        key: data.key,
        value:
            props.kind === 'seconds' && data.value !== ''
                ? Math.round(Number(data.value) * 1000)
                : props.kind === 'effort' && data.value === ''
                  ? null
                  : data.value,
    })).put(update.url(), { preserveScroll: true });
}

function useEnv(): void {
    form.clearErrors();
    form.delete(destroy.url({ key: props.setting.key }), {
        preserveScroll: true,
    });
}
</script>

<template>
    <form
        class="grid gap-2 border-b pb-4 last:border-b-0"
        :data-test="`ai-setting-${setting.key}`"
        @submit.prevent="save"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <Label :for="id">{{ $t(label) }}</Label>
            <span
                class="text-sm text-muted-foreground"
                :data-source="setting.source"
            >
                <template v-if="setting.source === 'here'">{{
                    $t('Set here')
                }}</template>
                <template v-else>
                    {{ $t('From .env:') }} {{ $t(shownEnv(setting.envValue)) }}
                </template>
            </span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <input
                v-if="kind === 'switch'"
                :id="id"
                v-model="form.value"
                type="checkbox"
                class="size-5 accent-primary"
                :aria-invalid="form.errors.value ? 'true' : undefined"
                :aria-describedby="
                    form.errors.value ? `${id}-error` : undefined
                "
            />
            <select
                v-else-if="kind === 'effort'"
                :id="id"
                v-model="form.value"
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                :aria-invalid="form.errors.value ? 'true' : undefined"
                :aria-describedby="
                    form.errors.value ? `${id}-error` : undefined
                "
            >
                <option value="">{{ $t('Model default') }}</option>
                <option v-for="effort in efforts" :key="effort" :value="effort">
                    {{ effort }}
                </option>
            </select>
            <Input
                v-else
                :id="id"
                :model-value="form.value as string | number"
                @update:model-value="form.value = $event"
                class="max-w-xs"
                :type="kind === 'text' ? 'text' : 'number'"
                :step="kind === 'decimal' ? '0.1' : '1'"
                :aria-invalid="form.errors.value ? 'true' : undefined"
                :aria-describedby="
                    form.errors.value ? `${id}-error` : undefined
                "
            />

            <div class="ml-auto flex gap-2">
                <Button
                    v-if="setting.source === 'here'"
                    type="button"
                    variant="outline"
                    :disabled="form.processing"
                    @click="useEnv"
                >
                    {{ $t('Use .env value') }}
                </Button>
                <Button type="submit" :disabled="form.processing">
                    {{ $t('Save') }}
                </Button>
            </div>
        </div>

        <InputError :id="`${id}-error`" :message="form.errors.value" />
        <InputError :message="form.errors.key" />
    </form>
</template>

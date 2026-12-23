<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, useTemplateRef } from 'vue';
import NotificationSettingsController from '@/actions/App/Modules/Reminders/Http/Controllers/NotificationSettingsController';
import FormActions from '@/components/FormActions.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import SaveButton from '@/components/SaveButton.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { pulse } from '@/composables/usePulse';
import { useSaveState } from '@/composables/useSaveState';
import { focusFirstError } from '@/lib/focusFirstError';
import type { ReminderPreference } from '@/types/reminders';

/**
 * "Reminders": one switch per reminder type; nudges also pick their time of day (on the quarter hour, in the user's
 * time zone).
 */
const props = defineProps<{
    reminders: ReminderPreference[];
    timezone: string;
    hasDevices: boolean;
}>();

const page = usePage();
const root = useTemplateRef<HTMLElement>('root');
const card = useTemplateRef<HTMLElement>('card');

const form = useForm({
    types: Object.fromEntries(
        props.reminders.map((reminder) => [
            reminder.type,
            { enabled: reminder.enabled, time: reminder.time },
        ]),
    ) as Record<string, { enabled: boolean; time: string | null }>,
});

/** Errors arrive keyed by dot path (types.{type}.time), which useForm's own typing does not know. */
function errorFor(type: string, field: 'enabled' | 'time'): string | undefined {
    return (form.errors as Record<string, string | undefined>)[
        `types.${type}.${field}`
    ];
}

/** The 96 quarter hours of a day, valued HH:MM and shown in the user's language ("7:30 PM", "19:30"). */
const times = computed(() => {
    const format = new Intl.DateTimeFormat(page.props.locale, {
        hour: 'numeric',
        minute: '2-digit',
    });

    return Array.from({ length: 96 }, (_, i) => {
        const hour = Math.floor(i / 4);
        const minute = (i % 4) * 15;

        return {
            value: `${String(hour).padStart(2, '0')}:${String(minute).padStart(2, '0')}`,
            label: format.format(new Date(2000, 0, 1, hour, minute)),
        };
    });
});

function describedBy(
    ...ids: (string | false | undefined)[]
): string | undefined {
    const list = ids.filter(Boolean).join(' ');

    return list || undefined;
}

// Save confirmation as on the other settings pages: spinner -> check, and the block pulses.
const save = useSaveState();

function submit() {
    form.put(NotificationSettingsController.update.url(), {
        preserveScroll: true,
        onStart: save.start,
        onSuccess: () => {
            save.succeed();
            pulse(card.value);
        },
        onError: () => void focusFirstError(root.value),
        onFinish: save.finish,
    });
}
</script>

<template>
    <div ref="card" class="space-y-6 rounded-xl" style="--pulse-scale: 1.01">
        <Heading
            variant="small"
            :title="$t('Reminders')"
            :description="
                $t('Times are in your time zone (:zone).', { zone: timezone })
            "
        />

        <p
            v-if="!hasDevices"
            class="rounded-xl border border-dashed p-4 text-sm text-muted-foreground"
        >
            {{
                $t(
                    'Reminders reach you once notifications are on for at least one device.',
                )
            }}
        </p>

        <form ref="root" class="space-y-6" @submit.prevent="submit">
            <div
                v-for="reminder in reminders"
                :key="reminder.type"
                role="group"
                :aria-labelledby="`reminder-${reminder.type}-label`"
                class="space-y-3"
                :data-reminder="reminder.type"
            >
                <div class="flex items-start gap-3">
                    <Checkbox
                        :id="`reminder-${reminder.type}`"
                        class="mt-0.5"
                        :model-value="form.types[reminder.type].enabled"
                        :aria-invalid="
                            errorFor(reminder.type, 'enabled')
                                ? 'true'
                                : undefined
                        "
                        :aria-describedby="
                            describedBy(
                                `reminder-${reminder.type}-description`,
                                errorFor(reminder.type, 'enabled') &&
                                    `reminder-${reminder.type}-error`,
                            )
                        "
                        @update:model-value="
                            form.types[reminder.type].enabled = $event === true
                        "
                    />
                    <div class="grid gap-1">
                        <Label
                            :id="`reminder-${reminder.type}-label`"
                            :for="`reminder-${reminder.type}`"
                        >
                            {{ reminder.label }}
                        </Label>
                        <p
                            :id="`reminder-${reminder.type}-description`"
                            class="text-sm text-muted-foreground"
                        >
                            {{ reminder.description }}
                        </p>
                        <InputError
                            :id="`reminder-${reminder.type}-error`"
                            :message="errorFor(reminder.type, 'enabled')"
                        />
                    </div>
                </div>

                <div v-if="reminder.kind === 'nudge'" class="grid gap-2 pl-7">
                    <Label :for="`reminder-${reminder.type}-time`">
                        {{ $t('Time') }}
                    </Label>
                    <Select
                        :model-value="
                            form.types[reminder.type].time ?? undefined
                        "
                        :disabled="!form.types[reminder.type].enabled"
                        @update:model-value="
                            form.types[reminder.type].time =
                                typeof $event === 'string' ? $event : null
                        "
                    >
                        <SelectTrigger
                            :id="`reminder-${reminder.type}-time`"
                            class="w-40"
                            :aria-invalid="
                                errorFor(reminder.type, 'time')
                                    ? 'true'
                                    : undefined
                            "
                            :aria-describedby="
                                errorFor(reminder.type, 'time')
                                    ? `reminder-${reminder.type}-time-error`
                                    : undefined
                            "
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent class="max-h-72">
                            <SelectItem
                                v-for="time in times"
                                :key="time.value"
                                :value="time.value"
                            >
                                {{ time.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError
                        :id="`reminder-${reminder.type}-time-error`"
                        :message="errorFor(reminder.type, 'time')"
                    />
                </div>
            </div>

            <FormActions>
                <SaveButton
                    :state="save.state.value"
                    :disabled="form.processing"
                    data-test="save-reminders-button"
                />
            </FormActions>
        </form>
    </div>
</template>

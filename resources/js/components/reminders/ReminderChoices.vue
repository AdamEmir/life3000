<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { Info } from '@lucide/vue';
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
import { nudgeSilenced, quarterHours } from '@/lib/quietHours';
import type { QuietHours, ReminderPreference } from '@/types/reminders';

/**
 * "Reminders": one switch per reminder type; nudges also pick their time of day (on the quarter hour, in the user's
 * time zone).
 */
const props = defineProps<{
    reminders: ReminderPreference[];
    timezone: string;
    hasDevices: boolean;
    quietHours: QuietHours;
    nudgeWindowMinutes: number;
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

const times = computed(() => quarterHours(page.props.locale));

/** The time label shown in the quiet-hours note. */
function labelFor(time: string | null): string {
    return times.value.find((t) => t.value === time)?.label ?? '';
}

/** Whether this nudge's whole window falls inside the saved quiet hours, so it would never be sent. */
function silenced(type: string): boolean {
    const choice = form.types[type];

    return (
        choice.enabled &&
        choice.time !== null &&
        nudgeSilenced(
            choice.time,
            props.quietHours.from,
            props.quietHours.until,
            props.nudgeWindowMinutes,
        )
    );
}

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
                    'Car, road tax and insight reminders always show under the bell. Turn on notifications on a device to also get them, and the daily nudges, as push notifications.',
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
                                describedBy(
                                    silenced(reminder.type) &&
                                        `reminder-${reminder.type}-quiet-note`,
                                    errorFor(reminder.type, 'time') &&
                                        `reminder-${reminder.type}-time-error`,
                                )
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
                    <p
                        v-if="silenced(reminder.type)"
                        :id="`reminder-${reminder.type}-quiet-note`"
                        class="flex items-start gap-2 text-sm text-muted-foreground"
                    >
                        <Info
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span>
                            {{
                                $t(
                                    ":time is inside your quiet hours, so this reminder won't be sent.",
                                    {
                                        time: labelFor(
                                            form.types[reminder.type].time,
                                        ),
                                    },
                                )
                            }}
                        </span>
                    </p>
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

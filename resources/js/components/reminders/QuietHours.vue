<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, useTemplateRef } from 'vue';
import QuietHoursController from '@/actions/App/Modules/Reminders/Http/Controllers/QuietHoursController';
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
import { quarterHours } from '@/lib/quietHours';
import type { QuietHours } from '@/types/reminders';

/**
 * "Quiet hours": no reminders between two quarter-hour times (in the user's time zone); due ones wait until the end.
 */
const props = defineProps<{
    quietHours: QuietHours;
    timezone: string;
}>();

const DEFAULT_FROM = '22:00';
const DEFAULT_UNTIL = '07:00';

const page = usePage();
const root = useTemplateRef<HTMLElement>('root');
const card = useTemplateRef<HTMLElement>('card');
const times = computed(() => quarterHours(page.props.locale));

const form = useForm({
    enabled: props.quietHours.from !== null && props.quietHours.until !== null,
    from: props.quietHours.from ?? DEFAULT_FROM,
    until: props.quietHours.until ?? DEFAULT_UNTIL,
});

const untilLabel = computed(
    () => times.value.find((time) => time.value === form.until)?.label ?? '',
);

const save = useSaveState();

function submit() {
    form.put(QuietHoursController.update.url(), {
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
    <div
        ref="card"
        class="space-y-6 rounded-xl"
        style="--pulse-scale: 1.01"
        data-test="quiet-hours"
    >
        <Heading variant="small" :title="$t('Quiet hours')" />

        <form ref="root" class="space-y-6" @submit.prevent="submit">
            <div class="flex items-center gap-3">
                <Checkbox
                    id="quiet-hours-enabled"
                    :model-value="form.enabled"
                    :aria-invalid="form.errors.enabled ? 'true' : undefined"
                    :aria-describedby="
                        form.errors.enabled
                            ? 'quiet-hours-enabled-error'
                            : undefined
                    "
                    @update:model-value="form.enabled = $event === true"
                />
                <Label for="quiet-hours-enabled">
                    {{ $t('No notifications between') }}
                </Label>
            </div>
            <InputError
                id="quiet-hours-enabled-error"
                :message="form.errors.enabled"
            />

            <div class="flex flex-wrap gap-4">
                <div class="grid gap-2">
                    <Label for="quiet-hours-from">{{ $t('From') }}</Label>
                    <Select
                        :model-value="form.from"
                        :disabled="!form.enabled"
                        @update:model-value="
                            form.from =
                                typeof $event === 'string' ? $event : form.from
                        "
                    >
                        <SelectTrigger
                            id="quiet-hours-from"
                            class="w-40"
                            :aria-invalid="
                                form.errors.from ? 'true' : undefined
                            "
                            :aria-describedby="
                                form.errors.from
                                    ? 'quiet-hours-from-error'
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
                        id="quiet-hours-from-error"
                        :message="form.errors.from"
                    />
                </div>

                <div class="grid gap-2">
                    <Label for="quiet-hours-until">{{ $t('Until') }}</Label>
                    <Select
                        :model-value="form.until"
                        :disabled="!form.enabled"
                        @update:model-value="
                            form.until =
                                typeof $event === 'string' ? $event : form.until
                        "
                    >
                        <SelectTrigger
                            id="quiet-hours-until"
                            class="w-40"
                            :aria-invalid="
                                form.errors.until ? 'true' : undefined
                            "
                            :aria-describedby="
                                form.errors.until
                                    ? 'quiet-hours-until-error'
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
                        id="quiet-hours-until-error"
                        :message="form.errors.until"
                    />
                </div>
            </div>

            <p class="text-sm text-muted-foreground">
                {{
                    $t(
                        'Times are in your time zone (:zone). Reminders due then wait until :time.',
                        { zone: timezone, time: untilLabel },
                    )
                }}
            </p>

            <FormActions>
                <SaveButton
                    :state="save.state.value"
                    :disabled="form.processing"
                    data-test="save-quiet-hours-button"
                />
            </FormActions>
        </form>
    </div>
</template>

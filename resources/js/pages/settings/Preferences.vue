<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { computed, useTemplateRef, ref } from 'vue';
import PreferencesController from '@/actions/App/Http/Controllers/Settings/PreferencesController';
import FormActions from '@/components/FormActions.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import SaveButton from '@/components/SaveButton.vue';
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
import { edit } from '@/routes/preferences';
import { focusFirstError } from '@/lib/focusFirstError';

const formEl = ref<{ $el: HTMLElement } | null>(null);

const props = defineProps<{
    preferences: {
        locale: 'en' | 'ms';
        timezone: string;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Language & time zone',
                href: edit(),
            },
        ],
    },
});

const languages = [
    { value: 'en', label: 'English' },
    { value: 'ms', label: 'Bahasa Melayu' },
] as const;

// The browser's own list of IANA zones; the saved zone is added in case the browser names it differently.
const timezones = computed(() =>
    Array.from(
        new Set([
            ...Intl.supportedValuesOf('timeZone'),
            props.preferences.timezone,
        ]),
    ).sort(),
);

// Save confirmation: the Save icon goes spinner -> check and the settings block pulses.
const save = useSaveState();
const card = useTemplateRef<HTMLElement>('card');

function onSaved() {
    save.succeed();
    pulse(card.value);
}
</script>

<template>
    <Head :title="$t('Language & time zone')" />

    <h1 class="sr-only">{{ $t('Language & time zone') }}</h1>

    <div ref="card" class="space-y-6 rounded-xl" style="--pulse-scale: 1.01">
        <Heading
            variant="small"
            :title="$t('Language & time zone')"
            :description="
                $t(
                    'Choose the language of the app and the time zone used for today’s date',
                )
            "
        />

        <Form
            ref="formEl"
            @error="focusFirstError(formEl?.$el)"
            v-bind="PreferencesController.update.form()"
            :options="{ preserveScroll: true }"
            class="space-y-6"
            v-slot="{ errors, processing }"
            @start="save.start"
            @success="onSaved"
            @finish="save.finish"
        >
            <div class="grid gap-2">
                <Label for="locale">{{ $t('Language') }}</Label>
                <Select name="locale" :default-value="preferences.locale">
                    <SelectTrigger
                        id="locale"
                        class="w-full"
                        :aria-invalid="errors.locale ? 'true' : undefined"
                        :aria-describedby="
                            errors.locale ? 'locale-error' : undefined
                        "
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="language in languages"
                            :key="language.value"
                            :value="language.value"
                        >
                            {{ language.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <InputError id="locale-error" :message="errors.locale" />
            </div>

            <div class="grid gap-2">
                <Label for="timezone">{{ $t('Time zone') }}</Label>
                <Select name="timezone" :default-value="preferences.timezone">
                    <SelectTrigger
                        id="timezone"
                        class="w-full"
                        :aria-invalid="errors.timezone ? 'true' : undefined"
                        :aria-describedby="
                            errors.timezone ? 'timezone-error' : undefined
                        "
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent class="max-h-72">
                        <SelectItem
                            v-for="zone in timezones"
                            :key="zone"
                            :value="zone"
                        >
                            {{ zone }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <InputError id="timezone-error" :message="errors.timezone" />
            </div>

            <FormActions>
                <SaveButton
                    :state="save.state.value"
                    :disabled="processing"
                    data-test="update-preferences-button"
                />
            </FormActions>
        </Form>
    </div>
</template>

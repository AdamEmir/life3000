<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import PreferencesController from '@/actions/App/Http/Controllers/Settings/PreferencesController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { edit } from '@/routes/preferences';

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
</script>

<template>
    <Head :title="$t('Language & time zone')" />

    <h1 class="sr-only">{{ $t('Language & time zone') }}</h1>

    <div class="space-y-6">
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
            v-bind="PreferencesController.update.form()"
            :options="{ preserveScroll: true }"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="locale">{{ $t('Language') }}</Label>
                <Select name="locale" :default-value="preferences.locale">
                    <SelectTrigger id="locale" class="w-full">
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
                <InputError :message="errors.locale" />
            </div>

            <div class="grid gap-2">
                <Label for="timezone">{{ $t('Time zone') }}</Label>
                <Select name="timezone" :default-value="preferences.timezone">
                    <SelectTrigger id="timezone" class="w-full">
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
                <InputError :message="errors.timezone" />
            </div>

            <div class="flex items-center gap-4">
                <Button
                    :disabled="processing"
                    data-test="update-preferences-button"
                >
                    {{ $t('Save') }}
                </Button>
            </div>
        </Form>
    </div>
</template>

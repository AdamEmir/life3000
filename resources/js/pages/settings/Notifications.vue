<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, toRef } from 'vue';
import DeviceList from '@/components/reminders/DeviceList.vue';
import PushDevicePanel from '@/components/reminders/PushDevicePanel.vue';
import QuietHours from '@/components/reminders/QuietHours.vue';
import ReminderChoices from '@/components/reminders/ReminderChoices.vue';
import { usePushDevice } from '@/composables/usePushDevice';
import { edit } from '@/routes/notifications';
import type {
    PushDevice,
    PushSettings,
    QuietHours as QuietHoursSetting,
    ReminderPreference,
} from '@/types/reminders';

const props = defineProps<{
    push: PushSettings;
    devices: PushDevice[];
    reminders: ReminderPreference[];
    timezone: string;
    quietHours: QuietHoursSetting;
    nudgeWindowMinutes: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Notifications',
                href: edit(),
            },
        ],
    },
});

const { state, busy, thisDeviceId, error, turnOn, turnOff } = usePushDevice(
    props.push,
    toRef(props, 'devices'),
);

const hasDevices = computed(() => props.devices.length > 0);
</script>

<template>
    <Head :title="$t('Notifications')" />

    <h1 class="sr-only">{{ $t('Notifications') }}</h1>

    <PushDevicePanel
        :state="state"
        :busy="busy"
        :error="error"
        @turn-on="turnOn"
        @turn-off="turnOff"
    />

    <DeviceList
        :devices="devices"
        :can-test="push.available"
        :this-device-id="thisDeviceId"
        :busy="busy"
        @remove-this-device="turnOff"
    />

    <QuietHours :quiet-hours="quietHours" :timezone="timezone" />

    <ReminderChoices
        :reminders="reminders"
        :timezone="timezone"
        :has-devices="hasDevices"
        :quiet-hours="quietHours"
        :nudge-window-minutes="nudgeWindowMinutes"
    />
</template>

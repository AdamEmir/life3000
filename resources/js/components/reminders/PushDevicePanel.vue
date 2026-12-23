<script setup lang="ts">
import { Loader2 } from '@lucide/vue';
import { computed, useTemplateRef, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import type { PushDeviceState } from '@/composables/usePushDevice';
import { focusFirstError } from '@/lib/focusFirstError';

/**
 * "This device": whether this browser gets notifications, why not when it cannot, and the switch to turn them on
 * or off. Presentational; the page owns usePushDevice and handles the events straight from the click.
 */
const props = defineProps<{
    state: PushDeviceState;
    busy: boolean;
    error: string | null;
}>();

defineEmits<{ turnOn: []; turnOff: [] }>();

const panel = useTemplateRef<HTMLElement>('panel');

const messages: Record<Exclude<PushDeviceState, 'checking'>, string> = {
    insecure: 'Notifications need a secure (https) connection.',
    'ios-install':
        'On iPhone and iPad, notifications work only in the installed app (iOS 16.4 or later). In Safari, tap Share, then Add to Home Screen, open Life3000 from your Home Screen and come back here.',
    unsupported:
        "This browser can't show notifications. Try Chrome, Edge, Firefox or Safari.",
    unavailable: "Notifications aren't set up on this server yet.",
    denied: "Notifications are blocked for this site. Allow them in your browser's site settings, then reload this page.",
    off: 'Notifications are off on this device.',
    on: 'Notifications are on for this device.',
};

const message = computed(() =>
    props.state === 'checking' ? null : messages[props.state],
);

watch(
    () => props.error,
    (error) => {
        if (error) {
            void focusFirstError(panel.value);
        }
    },
);
</script>

<template>
    <div ref="panel" class="space-y-4" data-test="push-device-panel">
        <Heading variant="small" :title="$t('This device')" />

        <p
            role="status"
            class="min-h-5 text-sm text-muted-foreground"
            :data-state="state"
        >
            <template v-if="message">{{ $t(message) }}</template>
            <span v-else class="sr-only">{{ $t('Checking…') }}</span>
        </p>

        <Button
            v-if="state === 'off'"
            type="button"
            :disabled="busy"
            :aria-busy="busy ? 'true' : undefined"
            data-test="push-turn-on"
            @click="$emit('turnOn')"
        >
            <Loader2
                v-if="busy"
                class="size-4 animate-spin"
                aria-hidden="true"
            />
            {{ $t('Turn on for this device') }}
        </Button>

        <Button
            v-else-if="state === 'on'"
            type="button"
            variant="outline"
            :disabled="busy"
            :aria-busy="busy ? 'true' : undefined"
            data-test="push-turn-off"
            @click="$emit('turnOff')"
        >
            <Loader2
                v-if="busy"
                class="size-4 animate-spin"
                aria-hidden="true"
            />
            {{ $t('Turn off for this device') }}
        </Button>

        <p
            v-if="error"
            role="alert"
            tabindex="-1"
            data-error-focus
            class="text-sm text-destructive-text outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
            data-test="push-device-error"
        >
            {{ error }}
        </p>
    </div>
</template>

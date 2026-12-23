<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Loader2 } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, useTemplateRef } from 'vue';
import PushDeviceController from '@/actions/App/Modules/Reminders/Http/Controllers/PushDeviceController';
import TestNotificationController from '@/actions/App/Modules/Reminders/Http/Controllers/TestNotificationController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useConfirm } from '@/composables/useConfirm';
import { focusFirstError } from '@/lib/focusFirstError';
import { formatDate } from '@/lib/format';
import type { PushDevice } from '@/types/reminders';

/**
 * "Your devices": every browser that gets this account's notifications, removing one, and a test push to all.
 * Removing this browser's own device is handed to the page (it also drops the browser's subscription).
 */
const props = defineProps<{
    devices: PushDevice[];
    /** Push keys are set on this server; without them a test cannot be sent. */
    canTest: boolean;
    thisDeviceId: number | null;
    /** This device is being turned on or off; its Remove waits until that is done. */
    busy: boolean;
}>();

const emit = defineEmits<{ removeThisDevice: [] }>();

const page = usePage();
const locale = computed(() => page.props.locale);
const { confirm } = useConfirm();
const root = useTemplateRef<HTMLElement>('root');

const testing = ref(false);
const testError = ref<string | null>(null);

async function remove(device: PushDevice) {
    const ok = await confirm({
        title: trans('Remove this device?'),
        text: trans('It will stop getting Life3000 notifications.'),
        confirmText: trans('Remove'),
        cancelText: trans('Cancel'),
        danger: true,
    });

    if (!ok) {
        return;
    }

    if (device.id === props.thisDeviceId) {
        emit('removeThisDevice');

        return;
    }

    router.delete(PushDeviceController.destroy(device.id), {
        preserveScroll: true,
    });
}

function sendTest() {
    if (testing.value) {
        return;
    }

    testError.value = null;

    router.post(
        TestNotificationController(),
        {},
        {
            preserveScroll: true,
            onStart: () => (testing.value = true),
            onError: (errors) => {
                testError.value =
                    errors.test ?? Object.values(errors)[0] ?? null;
                void focusFirstError(root.value);
            },
            onFinish: () => (testing.value = false),
        },
    );
}
</script>

<template>
    <div ref="root" class="space-y-4" data-test="device-list">
        <Heading variant="small" :title="$t('Your devices')" />

        <p
            v-if="devices.length === 0"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            {{ $t('No devices yet.') }}
        </p>

        <ul v-else class="divide-y rounded-2xl border bg-card">
            <li
                v-for="device in devices"
                :key="device.id"
                :data-device-id="device.id"
                class="flex items-center gap-2 p-3"
            >
                <div class="min-w-0 flex-1">
                    <p class="flex flex-wrap items-center gap-2 font-medium">
                        <span class="truncate">{{ device.label }}</span>
                        <Badge
                            v-if="device.id === thisDeviceId"
                            variant="secondary"
                        >
                            {{ $t('This device') }}
                        </Badge>
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            $t('Added :date', {
                                date: formatDate(device.addedOn, locale),
                            })
                        }}
                    </p>
                </div>

                <Button
                    type="button"
                    variant="ghost"
                    :disabled="busy && device.id === thisDeviceId"
                    :aria-label="$t('Remove :device', { device: device.label })"
                    @click="remove(device)"
                >
                    {{ $t('Remove') }}
                </Button>
            </li>
        </ul>

        <div class="space-y-2">
            <Button
                type="button"
                variant="outline"
                :disabled="devices.length === 0 || !canTest || testing"
                :aria-busy="testing ? 'true' : undefined"
                :aria-describedby="
                    testError ? 'test-hint test-error' : 'test-hint'
                "
                data-test="send-test-notification"
                @click="sendTest"
            >
                <Loader2
                    v-if="testing"
                    class="size-4 animate-spin"
                    aria-hidden="true"
                />
                {{ $t('Send a test notification') }}
            </Button>
            <p id="test-hint" class="text-sm text-muted-foreground">
                {{
                    canTest
                        ? $t('Sent to all your devices.')
                        : $t("Notifications aren't set up on this server yet.")
                }}
            </p>
            <InputError
                id="test-error"
                :message="testError ?? undefined"
                :tabindex="-1"
                :data-error-focus="testError ? '' : undefined"
            />
        </div>
    </div>
</template>

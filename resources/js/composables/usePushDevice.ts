import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { onMounted, ref, watch } from 'vue';
import type { Ref } from 'vue';
import PushDeviceController from '@/actions/App/Modules/Reminders/Http/Controllers/PushDeviceController';
import {
    currentSubscription,
    pushSupport,
    sha256Hex,
    subscriptionPayload,
    urlBase64ToUint8Array,
} from '@/lib/push';
import type { PushDevice, PushSettings } from '@/types/reminders';

export type PushDeviceState =
    | 'checking'
    | 'insecure'
    | 'ios-install'
    | 'unsupported'
    | 'unavailable'
    | 'denied'
    | 'off'
    | 'on';

/** How long turning on waits for the service worker to be active. */
const WORKER_LIMIT_MS = 10_000;

/** The wait for something the browser never finished (here: an active service worker). */
class TimedOut extends Error {}

function withLimit<T>(promise: Promise<T>, ms: number): Promise<T> {
    return new Promise<T>((resolve, reject) => {
        const timer = window.setTimeout(
            () => reject(new TimedOut('Timed out')),
            ms,
        );

        promise.then(
            (value) => {
                window.clearTimeout(timer);
                resolve(value);
            },
            (error: unknown) => {
                window.clearTimeout(timer);
                reject(error);
            },
        );
    });
}

function sameBytes(a: ArrayBuffer, b: Uint8Array): boolean {
    const left = new Uint8Array(a);

    return left.length === b.length && left.every((byte, i) => byte === b[i]);
}

/** The first validation message from a store or destroy visit (endpoint, then keys.*, then anything). */
function firstError(errors: Record<string, string>): string | null {
    const keys = Object.keys(errors);
    const key =
        keys.find((k) => k === 'endpoint') ??
        keys.find((k) => k.startsWith('keys.')) ??
        keys[0];

    return key ? errors[key] : null;
}

/**
 * Push on this browser: whether it can, whether it is on (its subscription is one of the account's devices), and
 * turning it on or off. Re-checks whenever the device list changes.
 */
export function usePushDevice(push: PushSettings, devices: Ref<PushDevice[]>) {
    const state = ref<PushDeviceState>('checking');
    const busy = ref(false);
    const thisDeviceId = ref<number | null>(null);
    const error = ref<string | null>(null);

    // A newer check wins over one still waiting on the browser.
    let checks = 0;

    async function evaluate(): Promise<void> {
        const check = ++checks;
        const settle = (next: PushDeviceState, id: number | null = null) => {
            if (check === checks) {
                state.value = next;
                thisDeviceId.value = id;
            }
        };

        const support = pushSupport();

        if (support !== 'supported') {
            return settle(support);
        }

        if (!push.available || !push.publicKey) {
            return settle('unavailable');
        }

        if (Notification.permission === 'denied') {
            return settle('denied');
        }

        try {
            const sub = await currentSubscription();

            if (!sub) {
                return settle('off');
            }

            const hash = await sha256Hex(sub.endpoint);
            const device = devices.value.find((d) => d.endpointHash === hash);

            settle(device ? 'on' : 'off', device?.id ?? null);
        } catch {
            settle('off');
        }
    }

    /** Subscribe this browser and register it. Call straight from the click: Safari asks only inside a gesture. */
    async function turnOn(): Promise<void> {
        if (busy.value || !push.publicKey) {
            return;
        }

        busy.value = true;
        error.value = null;

        try {
            const permission = await Notification.requestPermission();

            if (permission === 'denied') {
                checks++;
                state.value = 'denied';
                busy.value = false;

                return;
            }

            if (permission !== 'granted') {
                error.value = trans(
                    "Notifications weren't allowed. Choose Allow when your browser asks.",
                );
                busy.value = false;

                return;
            }

            const registration = await withLimit(
                navigator.serviceWorker.ready,
                WORKER_LIMIT_MS,
            );
            const applicationServerKey = urlBase64ToUint8Array(push.publicKey);
            let sub = await registration.pushManager.getSubscription();

            // A subscription made with another server key (keys were rotated) cannot receive our pushes.
            const key = sub?.options.applicationServerKey;

            if (sub && key && !sameBytes(key, applicationServerKey)) {
                await sub.unsubscribe();
                sub = null;
            }

            sub ??= await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey,
            });

            router.post(
                PushDeviceController.store(),
                subscriptionPayload(sub),
                {
                    preserveScroll: true,
                    onError: (errors) => {
                        error.value = firstError(errors);
                    },
                    onFinish: () => {
                        busy.value = false;
                    },
                },
            );
        } catch (thrown) {
            // No worker at all after the wait (it was never registered on this page load): a reload registers it.
            const noWorker =
                thrown instanceof TimedOut &&
                !(await navigator.serviceWorker
                    .getRegistration()
                    .catch(() => undefined));

            error.value = noWorker
                ? trans(
                      "Notifications can't start on this page yet. Reload the page and try again.",
                  )
                : trans(
                      "Couldn't turn on notifications on this device. Try again.",
                  );
            busy.value = false;
        }
    }

    /** Remove this browser's device, then drop its subscription. Resolves when the visit has finished. */
    function turnOff(): Promise<void> {
        const id = thisDeviceId.value;

        if (busy.value || id === null) {
            return Promise.resolve();
        }

        busy.value = true;
        error.value = null;

        return new Promise<void>((resolve) => {
            router.delete(PushDeviceController.destroy(id), {
                preserveScroll: true,
                onSuccess: async () => {
                    try {
                        await (await currentSubscription())?.unsubscribe();
                    } catch {
                        // The device is gone server-side; a stale subscription receives nothing.
                    }
                },
                onError: (errors) => {
                    error.value = firstError(errors);
                },
                onFinish: () => {
                    busy.value = false;
                    resolve();
                },
            });
        });
    }

    onMounted(() => void evaluate());
    watch(devices, () => void evaluate(), { deep: true });

    return {
        state,
        busy,
        thisDeviceId,
        error,
        turnOn,
        turnOff,
    };
}

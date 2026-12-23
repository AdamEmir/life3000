<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import ServiceTypeController from '@/actions/App/Modules/Vehicles/Http/Controllers/ServiceTypeController';
import VehicleScheduleController from '@/actions/App/Modules/Vehicles/Http/Controllers/VehicleScheduleController';
import FormActions from '@/components/FormActions.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import { focusFirstError } from '@/lib/focusFirstError';
import type { ServiceType, UpcomingService } from '@/types/vehicles';

/**
 * Which services this car tracks and how often: edit each interval, stop tracking, track another service, and
 * add or delete the user's own service types.
 */
const props = defineProps<{
    vehicleId: number;
    tracked: UpcomingService[];
    serviceTypes: ServiceType[];
}>();

const { confirm } = useConfirm();

type Draft = { km: string; months: string; errors: Record<string, string> };
const drafts = reactive<Record<number, Draft>>({});

function draft(service: UpcomingService): Draft {
    return (drafts[service.serviceTypeId] ??= {
        km: service.intervalKm != null ? String(service.intervalKm) : '',
        months:
            service.intervalMonths != null
                ? String(service.intervalMonths)
                : '',
        errors: {},
    });
}

// One message for the two interval fields: the km error comes first.
const intervalMessage = (errors: Record<string, string>) =>
    errors.interval_km ?? errors.interval_months;

function saveInterval(service: UpcomingService, event: Event) {
    const form = event.currentTarget as HTMLElement;
    const d = draft(service);
    router.put(
        VehicleScheduleController.update.url([
            props.vehicleId,
            service.serviceTypeId,
        ]),
        { interval_km: d.km, interval_months: d.months },
        {
            preserveScroll: true,
            onSuccess: () => (d.errors = {}),
            onError: (errors) => {
                d.errors = errors;
                void focusFirstError(form);
            },
        },
    );
}

async function untrack(service: UpcomingService) {
    const ok = await confirm({
        title: trans('Stop tracking :service?', { service: service.name }),
        text: trans('Its service history stays.'),
        confirmText: trans('Stop tracking'),
        cancelText: trans('Cancel'),
    });

    if (ok) {
        router.delete(
            VehicleScheduleController.destroy.url([
                props.vehicleId,
                service.serviceTypeId,
            ]),
            { preserveScroll: true },
        );
    }
}

const untracked = computed(() =>
    props.serviceTypes.filter(
        (t) => !props.tracked.some((s) => s.serviceTypeId === t.id),
    ),
);
const toTrack = ref<string>('');
const trackKm = ref('');
const trackMonths = ref('');
const trackErrors = ref<Record<string, string>>({});

// Picking a service fills its default interval, which the user can change before tracking it.
watch(toTrack, (id) => {
    const type = untracked.value.find((t) => String(t.id) === id);
    trackKm.value =
        type?.defaultIntervalKm != null ? String(type.defaultIntervalKm) : '';
    trackMonths.value =
        type?.defaultIntervalMonths != null
            ? String(type.defaultIntervalMonths)
            : '';
    trackErrors.value = {};
});

function track(event: Event) {
    const form = event.currentTarget as HTMLElement;
    const type = untracked.value.find((t) => String(t.id) === toTrack.value);

    if (!type) {
        return;
    }

    router.put(
        VehicleScheduleController.update.url([props.vehicleId, type.id]),
        { interval_km: trackKm.value, interval_months: trackMonths.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                toTrack.value = '';
            },
            onError: (errors) => {
                trackErrors.value = errors;
                void focusFirstError(form);
            },
        },
    );
}

const custom = useForm({
    name: '',
    default_interval_km: '',
    default_interval_months: '',
});
const customTypes = computed(() =>
    props.serviceTypes.filter((t) => t.isCustom),
);
const deleteError = ref<string | undefined>();
const customForm = ref<HTMLElement | null>(null);

function addCustom() {
    custom.submit(ServiceTypeController.store(), {
        preserveScroll: true,
        onSuccess: () => custom.reset(),
        onError: () => void focusFirstError(customForm.value),
    });
}

async function removeCustom(type: ServiceType) {
    const ok = await confirm({
        title: trans('Delete :service?', { service: type.name }),
        confirmText: trans('Delete'),
        cancelText: trans('Cancel'),
        danger: true,
    });

    if (ok) {
        router.delete(ServiceTypeController.destroy.url(type.id), {
            preserveScroll: true,
            onSuccess: () => (deleteError.value = undefined),
            onError: async (errors) => {
                deleteError.value = errors.service_type;
                await nextTick();
                document.getElementById('custom-delete-error')?.focus();
            },
        });
    }
}
</script>

<template>
    <div class="space-y-6">
        <section aria-labelledby="tracked-title" class="space-y-3">
            <h3 id="tracked-title" class="font-semibold">
                {{ $t('Tracked services') }}
            </h3>
            <ul class="divide-y rounded-xl border">
                <li
                    v-for="service in tracked"
                    :key="service.serviceTypeId"
                    class="space-y-2 p-3"
                >
                    <div class="flex items-center justify-between gap-2">
                        <p class="font-medium">{{ service.name }}</p>
                        <Button
                            type="button"
                            variant="ghost"
                            class="h-11"
                            @click="untrack(service)"
                        >
                            {{ $t('Stop tracking') }}
                        </Button>
                    </div>
                    <form
                        class="grid grid-cols-[1fr_1fr_auto] items-end gap-2"
                        @submit.prevent="saveInterval(service, $event)"
                    >
                        <div class="grid gap-1">
                            <Label
                                :for="`interval-km-${service.serviceTypeId}`"
                                class="text-xs"
                            >
                                {{ $t('Every (km)') }}
                            </Label>
                            <Input
                                :id="`interval-km-${service.serviceTypeId}`"
                                v-model="draft(service).km"
                                inputmode="numeric"
                                autocomplete="off"
                                class="h-11"
                                :aria-invalid="
                                    draft(service).errors.interval_km
                                        ? 'true'
                                        : undefined
                                "
                                :aria-describedby="
                                    intervalMessage(draft(service).errors)
                                        ? `interval-${service.serviceTypeId}-error`
                                        : undefined
                                "
                            />
                        </div>
                        <div class="grid gap-1">
                            <Label
                                :for="`interval-months-${service.serviceTypeId}`"
                                class="text-xs"
                            >
                                {{ $t('Every (months)') }}
                            </Label>
                            <Input
                                :id="`interval-months-${service.serviceTypeId}`"
                                v-model="draft(service).months"
                                inputmode="numeric"
                                autocomplete="off"
                                class="h-11"
                                :aria-invalid="
                                    draft(service).errors.interval_months &&
                                    !draft(service).errors.interval_km
                                        ? 'true'
                                        : undefined
                                "
                                :aria-describedby="
                                    intervalMessage(draft(service).errors)
                                        ? `interval-${service.serviceTypeId}-error`
                                        : undefined
                                "
                            />
                        </div>
                        <Button type="submit" variant="outline" class="h-11">
                            {{ $t('Save') }}
                        </Button>
                        <InputError
                            :id="`interval-${service.serviceTypeId}-error`"
                            class="col-span-3"
                            :message="intervalMessage(draft(service).errors)"
                        />
                    </form>
                </li>
            </ul>

            <form
                v-if="untracked.length > 0"
                class="grid grid-cols-2 items-end gap-2 sm:grid-cols-[2fr_1fr_1fr_auto]"
                @submit.prevent="track($event)"
            >
                <div class="col-span-2 grid gap-1 sm:col-span-1">
                    <Label for="track-type">{{
                        $t('Track another service')
                    }}</Label>
                    <select
                        id="track-type"
                        v-model="toTrack"
                        class="h-11 rounded-lg border border-input bg-transparent px-3 text-sm dark:bg-input/30"
                    >
                        <option value="" disabled>
                            {{ $t('Choose a service') }}
                        </option>
                        <option
                            v-for="type in untracked"
                            :key="type.id"
                            :value="String(type.id)"
                        >
                            {{ type.name }}
                        </option>
                    </select>
                </div>
                <div class="grid gap-1">
                    <Label for="track-km" class="text-xs">{{
                        $t('Every (km)')
                    }}</Label>
                    <Input
                        id="track-km"
                        v-model="trackKm"
                        inputmode="numeric"
                        autocomplete="off"
                        class="h-11"
                        :disabled="toTrack === ''"
                        :aria-invalid="
                            trackErrors.interval_km ? 'true' : undefined
                        "
                        :aria-describedby="
                            intervalMessage(trackErrors)
                                ? 'track-interval-error'
                                : undefined
                        "
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="track-months" class="text-xs">{{
                        $t('Every (months)')
                    }}</Label>
                    <Input
                        id="track-months"
                        v-model="trackMonths"
                        inputmode="numeric"
                        autocomplete="off"
                        class="h-11"
                        :disabled="toTrack === ''"
                        :aria-invalid="
                            trackErrors.interval_months &&
                            !trackErrors.interval_km
                                ? 'true'
                                : undefined
                        "
                        :aria-describedby="
                            intervalMessage(trackErrors)
                                ? 'track-interval-error'
                                : undefined
                        "
                    />
                </div>
                <Button
                    type="submit"
                    variant="outline"
                    class="col-span-2 h-11 sm:col-span-1"
                    :disabled="toTrack === ''"
                >
                    {{ $t('Track') }}
                </Button>
                <InputError
                    id="track-interval-error"
                    class="col-span-2 sm:col-span-4"
                    :message="intervalMessage(trackErrors)"
                />
            </form>
        </section>

        <section aria-labelledby="custom-title" class="space-y-3">
            <h3 id="custom-title" class="font-semibold">
                {{ $t('Your own services') }}
            </h3>
            <ul
                v-if="customTypes.length > 0"
                class="divide-y rounded-xl border"
            >
                <li
                    v-for="type in customTypes"
                    :key="type.id"
                    class="flex items-center justify-between gap-2 p-2 pl-3"
                >
                    <span>{{ type.name }}</span>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-11"
                        :aria-label="
                            $t('Delete :service', { service: type.name })
                        "
                        @click="removeCustom(type)"
                    >
                        <Trash2 />
                    </Button>
                </li>
            </ul>
            <InputError
                id="custom-delete-error"
                :message="deleteError"
                :tabindex="deleteError ? -1 : undefined"
            />

            <form
                ref="customForm"
                class="grid gap-3 sm:grid-cols-3"
                @submit.prevent="addCustom"
            >
                <div class="grid gap-1 sm:col-span-3">
                    <Label for="custom-name">{{ $t('Name') }}</Label>
                    <Input
                        id="custom-name"
                        v-model="custom.name"
                        maxlength="60"
                        class="h-11"
                        required
                        :aria-invalid="custom.errors.name ? 'true' : undefined"
                        :aria-describedby="
                            custom.errors.name ? 'custom-name-error' : undefined
                        "
                    />
                    <InputError
                        id="custom-name-error"
                        :message="custom.errors.name"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="custom-km">{{ $t('Every (km)') }}</Label>
                    <Input
                        id="custom-km"
                        v-model="custom.default_interval_km"
                        inputmode="numeric"
                        autocomplete="off"
                        class="h-11"
                        :aria-invalid="
                            custom.errors.default_interval_km
                                ? 'true'
                                : undefined
                        "
                        :aria-describedby="
                            custom.errors.default_interval_km
                                ? 'custom-km-error'
                                : undefined
                        "
                    />
                    <InputError
                        id="custom-km-error"
                        :message="custom.errors.default_interval_km"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="custom-months">{{
                        $t('Every (months)')
                    }}</Label>
                    <Input
                        id="custom-months"
                        v-model="custom.default_interval_months"
                        inputmode="numeric"
                        autocomplete="off"
                        class="h-11"
                        :aria-invalid="
                            custom.errors.default_interval_months
                                ? 'true'
                                : undefined
                        "
                        :aria-describedby="
                            custom.errors.default_interval_months
                                ? 'custom-months-error'
                                : undefined
                        "
                    />
                    <InputError
                        id="custom-months-error"
                        :message="custom.errors.default_interval_months"
                    />
                </div>
                <FormActions class="sm:col-span-3">
                    <Button
                        type="submit"
                        variant="outline"
                        class="h-11"
                        :disabled="custom.processing"
                    >
                        {{ $t('Add a custom service') }}
                    </Button>
                </FormActions>
            </form>
        </section>
    </div>
</template>

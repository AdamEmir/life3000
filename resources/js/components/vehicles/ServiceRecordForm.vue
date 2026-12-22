<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import ServiceRecordController from '@/actions/App/Modules/Vehicles/Http/Controllers/ServiceRecordController';
import InputError from '@/components/InputError.vue';
import SaveButton from '@/components/SaveButton.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useSaveState } from '@/composables/useSaveState';
import type { ServiceRecord, ServiceType } from '@/types/vehicles';

/**
 * Log or edit a visit: date, km, the services done (tracked ones listed first, the rest behind "Show all
 * services"; a checked one is always listed), an optional cost per service, workshop, total and notes.
 */
const props = defineProps<{
    vehicleId: number;
    today: string;
    serviceTypes: ServiceType[];
    /** Service type ids this car tracks: listed first. */
    trackedIds: number[];
    record?: ServiceRecord;
    /** Service type ids to check when the form opens ("Log last service"). */
    preselect?: number[];
}>();
const emit = defineEmits<{ saved: [] }>();

type Pick = { checked: boolean; cost: string };

const picks = reactive<Record<number, Pick>>(
    Object.fromEntries(
        props.serviceTypes.map((type) => {
            const item = props.record?.items.find(
                (i) => i.serviceTypeId === type.id,
            );

            return [
                type.id,
                {
                    checked:
                        Boolean(item) ||
                        (props.preselect ?? []).includes(type.id),
                    cost: item?.cost != null ? String(item.cost) : '',
                },
            ];
        }),
    ),
);

const tracked = computed(() =>
    props.serviceTypes.filter((t) => props.trackedIds.includes(t.id)),
);
const others = computed(() =>
    props.serviceTypes.filter((t) => !props.trackedIds.includes(t.id)),
);
const showAll = ref(
    others.value.some((t) => picks[t.id]?.checked) ||
        tracked.value.length === 0,
);
// Services outside the tracked list that were checked when the list was collapsed: they stay listed, so an
// unchecked one does not vanish from under the user's focus.
const kept = ref<number[]>([]);
// Collapsed, the list still shows every checked service: whatever will be sent, and its errors, is on screen.
const visible = computed(() =>
    showAll.value
        ? [...tracked.value, ...others.value]
        : [
              ...tracked.value,
              ...others.value.filter(
                  (t) => picks[t.id]?.checked || kept.value.includes(t.id),
              ),
          ],
);

function toggleShowAll() {
    if (showAll.value) {
        kept.value = others.value
            .filter((t) => picks[t.id]?.checked)
            .map((t) => t.id);
    }

    showAll.value = !showAll.value;
}

const form = useForm({
    serviced_on: props.record?.servicedOn ?? props.today,
    odometer_km: props.record ? String(props.record.odometerKm) : '',
    workshop: props.record?.workshop ?? '',
    total_cost:
        props.record?.totalCost != null ? String(props.record.totalCost) : '',
    notes: props.record?.notes ?? '',
});

// The order the items were sent in, so errors like items.2.cost land beside the right service.
const sentOrder = ref<number[]>([]);
const save = useSaveState();

function itemError(
    typeId: number,
    field: 'service_type_id' | 'cost',
): string | undefined {
    const index = sentOrder.value.indexOf(typeId);
    const errors = form.errors as Record<string, string | undefined>;

    return index === -1 ? undefined : errors[`items.${index}.${field}`];
}

function submit() {
    sentOrder.value = props.serviceTypes
        .filter((t) => picks[t.id]?.checked)
        .map((t) => t.id);

    const target = props.record
        ? ServiceRecordController.update([props.vehicleId, props.record.id])
        : ServiceRecordController.store(props.vehicleId);

    form.transform((data) => ({
        ...data,
        items: sentOrder.value.map((id) => ({
            service_type_id: id,
            cost: picks[id]?.cost ?? '',
        })),
    })).submit(target, {
        preserveScroll: true,
        onStart: save.start,
        onSuccess: () => {
            save.succeed();
            emit('saved');
        },
        onFinish: save.finish,
    });
}
</script>

<template>
    <form class="space-y-4" @submit.prevent="submit">
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="grid gap-2">
                <Label for="record-date">{{ $t('Service date') }}</Label>
                <Input
                    id="record-date"
                    v-model="form.serviced_on"
                    type="date"
                    :max="today"
                    class="h-11"
                    required
                />
                <InputError :message="form.errors.serviced_on" />
            </div>
            <div class="grid gap-2">
                <Label for="record-km">{{ $t('Odometer (km)') }}</Label>
                <Input
                    id="record-km"
                    v-model="form.odometer_km"
                    inputmode="numeric"
                    autocomplete="off"
                    class="h-11"
                    required
                />
                <InputError :message="form.errors.odometer_km" />
            </div>
        </div>

        <fieldset class="space-y-2">
            <legend class="mb-2 text-sm font-medium">
                {{ $t('Services done') }}
            </legend>
            <ul class="divide-y rounded-xl border">
                <li
                    v-for="type in visible"
                    :key="type.id"
                    class="grid grid-cols-[1fr_7rem] items-center gap-2 p-2"
                >
                    <label
                        class="flex min-h-11 cursor-pointer items-center gap-3 px-1"
                    >
                        <input
                            v-model="picks[type.id]!.checked"
                            type="checkbox"
                            class="size-5 accent-primary"
                            :data-service-type="type.id"
                        />
                        <span>{{ type.name }}</span>
                    </label>
                    <Input
                        v-show="picks[type.id]?.checked"
                        v-model="picks[type.id]!.cost"
                        inputmode="decimal"
                        autocomplete="off"
                        class="h-11"
                        :placeholder="$t('Cost (RM)')"
                        :aria-label="
                            $t('Cost of :service (RM)', { service: type.name })
                        "
                    />
                    <InputError
                        class="col-span-2"
                        :message="
                            itemError(type.id, 'service_type_id') ??
                            itemError(type.id, 'cost')
                        "
                    />
                </li>
            </ul>
            <Button
                v-if="others.length > 0"
                type="button"
                variant="ghost"
                class="h-11 px-3"
                :aria-expanded="showAll"
                @click="toggleShowAll"
            >
                {{
                    showAll
                        ? $t('Show tracked services only')
                        : $t('Show all services')
                }}
            </Button>
            <InputError
                :message="form.errors['items' as keyof typeof form.errors]"
            />
        </fieldset>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="grid gap-2">
                <Label for="record-workshop">{{ $t('Workshop') }}</Label>
                <Input
                    id="record-workshop"
                    v-model="form.workshop"
                    maxlength="100"
                    class="h-11"
                />
                <InputError :message="form.errors.workshop" />
            </div>
            <div class="grid gap-2">
                <Label for="record-total">{{ $t('Total cost (RM)') }}</Label>
                <Input
                    id="record-total"
                    v-model="form.total_cost"
                    inputmode="decimal"
                    autocomplete="off"
                    class="h-11"
                />
                <InputError :message="form.errors.total_cost" />
            </div>
            <div class="grid gap-2 sm:col-span-2">
                <Label for="record-notes">{{ $t('Notes') }}</Label>
                <Input
                    id="record-notes"
                    v-model="form.notes"
                    maxlength="1000"
                    class="h-11"
                />
                <InputError :message="form.errors.notes" />
            </div>
        </div>

        <SaveButton :state="save.state.value" class="h-11 w-full sm:w-auto" />
    </form>
</template>

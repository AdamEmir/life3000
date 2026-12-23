<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, nextTick, reactive, ref } from 'vue';
import ServiceRecordController from '@/actions/App/Modules/Vehicles/Http/Controllers/ServiceRecordController';
import FormActions from '@/components/FormActions.vue';
import InputError from '@/components/InputError.vue';
import SaveButton from '@/components/SaveButton.vue';
import AiReceiptPanel from '@/components/vehicles/AiReceiptPanel.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useSaveState } from '@/composables/useSaveState';
import { focusFirstError } from '@/lib/focusFirstError';
import type { ReceiptEstimate } from '@/types/llm';
import type { ServiceRecord, ServiceType } from '@/types/vehicles';

/**
 * Log or edit a visit: date, km, the services done (tracked ones listed first, the rest behind "Show all
 * services"; a checked one is always listed), an optional cost per service, workshop, total and notes.
 *
 * A new record opened with a receipt photo shows the AI panel: its estimate fills the fields it read (the rest stay
 * as they are) and checks the matching services, and Save sends the draft's id so the record keeps its source and
 * the photo. Nothing is saved until the user presses Save.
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
    /** A receipt photo to read with the AI (a new record only). */
    receipt?: File;
}>();
const emit = defineEmits<{ saved: [] }>();

type Pick = { checked: boolean; cost: string };

const root = ref<HTMLElement | null>(null);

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

// The AI read the fields came from; Save sends it so the record keeps its source and receipt photo.
const draftId = ref<number | null>(null);
// A read that found nothing usable: the user is told, and no draft is kept (nothing was filled in from it).
const readNothing = ref(false);
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

async function onEstimated(estimate: ReceiptEstimate, id: number) {
    const matched = estimate.items.flatMap((item) => {
        const type = props.serviceTypes.find((t) => t.key === item.serviceKey);

        return type ? [{ type, cost: item.cost }] : [];
    });
    const filled =
        estimate.servicedOn !== null ||
        estimate.odometerKm !== null ||
        estimate.workshop !== null ||
        estimate.totalCost !== null ||
        estimate.notes !== null ||
        matched.length > 0;

    readNothing.value = !filled;

    if (!filled) {
        return;
    }

    if (estimate.servicedOn !== null) {
        form.serviced_on = estimate.servicedOn;
    }

    if (estimate.odometerKm !== null) {
        form.odometer_km = String(estimate.odometerKm);
    }

    if (estimate.workshop !== null) {
        form.workshop = estimate.workshop;
    }

    if (estimate.totalCost !== null) {
        form.total_cost = String(estimate.totalCost);
    }

    if (estimate.notes !== null) {
        form.notes = estimate.notes;
    }

    for (const { type, cost } of matched) {
        const pick = picks[type.id];

        if (pick) {
            pick.checked = true;
            pick.cost = cost !== null ? String(cost) : '';
        }

        // A service this car does not track is behind "Show all services": open it so the checked one is seen.
        if (!props.trackedIds.includes(type.id)) {
            showAll.value = true;
        }
    }

    draftId.value = id;
    await nextTick();
    document.getElementById('receipt-ai-banner')?.focus();
}

function itemError(
    typeId: number,
    field: 'service_type_id' | 'cost',
): string | undefined {
    const index = sentOrder.value.indexOf(typeId);
    return index === -1 ? undefined : errors.value[`items.${index}.${field}`];
}

// One message per service: a service error comes before a cost error.
const itemMessage = (typeId: number) =>
    itemError(typeId, 'service_type_id') ?? itemError(typeId, 'cost');

function submit() {
    sentOrder.value = props.serviceTypes
        .filter((t) => picks[t.id]?.checked)
        .map((t) => t.id);

    const target = props.record
        ? ServiceRecordController.update([props.vehicleId, props.record.id])
        : ServiceRecordController.store(props.vehicleId);

    form.transform((data) => ({
        ...data,
        ...(props.record ? {} : { draft_id: draftId.value }),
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
        onError: (refused) => {
            // The read is gone or not ready (expired, pruned): the next Save sends the fields as typed.
            if (refused.draft_id) {
                draftId.value = null;
            }

            void focusFirstError(root.value);
        },
        onFinish: save.finish,
    });
}
</script>

<template>
    <form ref="root" class="space-y-4" @submit.prevent="submit">
        <AiReceiptPanel
            v-if="receipt && !record"
            :vehicle-id="vehicleId"
            :receipt="receipt"
            @estimated="onEstimated"
        />

        <p
            v-if="readNothing && draftId === null"
            role="status"
            class="text-sm text-muted-foreground"
        >
            {{
                $t(
                    'Nothing could be read from this receipt. Enter it yourself.',
                )
            }}
        </p>
        <div
            v-if="draftId !== null || errors.draft_id"
            class="flex flex-wrap items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 p-3 dark:border-amber-400/40 dark:bg-amber-400/10"
        >
            <p
                id="receipt-ai-banner"
                tabindex="-1"
                class="min-w-0 flex-1 text-sm font-medium text-amber-950 outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background dark:text-amber-100"
            >
                {{ $t('Read from your receipt: check it, then save.') }}
            </p>
            <InputError
                id="record-draft-error"
                class="w-full"
                :message="errors.draft_id"
                :tabindex="errors.draft_id ? -1 : undefined"
                :data-error-focus="errors.draft_id ? '' : undefined"
            />
        </div>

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
                    :aria-invalid="form.errors.serviced_on ? 'true' : undefined"
                    :aria-describedby="
                        form.errors.serviced_on
                            ? 'record-date-error'
                            : undefined
                    "
                />
                <InputError
                    id="record-date-error"
                    :message="form.errors.serviced_on"
                />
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
                    :aria-invalid="form.errors.odometer_km ? 'true' : undefined"
                    :aria-describedby="
                        form.errors.odometer_km ? 'record-km-error' : undefined
                    "
                />
                <InputError
                    id="record-km-error"
                    :message="form.errors.odometer_km"
                />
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
                            class="size-5 accent-primary dark:accent-ring"
                            :data-service-type="type.id"
                            :aria-invalid="
                                itemError(type.id, 'service_type_id')
                                    ? 'true'
                                    : undefined
                            "
                            :aria-describedby="
                                itemMessage(type.id)
                                    ? `record-item-${type.id}-error`
                                    : undefined
                            "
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
                        :aria-invalid="
                            itemError(type.id, 'cost') &&
                            !itemError(type.id, 'service_type_id')
                                ? 'true'
                                : undefined
                        "
                        :aria-describedby="
                            itemMessage(type.id)
                                ? `record-item-${type.id}-error`
                                : undefined
                        "
                    />
                    <InputError
                        :id="`record-item-${type.id}-error`"
                        class="col-span-2"
                        :message="itemMessage(type.id)"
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
                id="record-items-error"
                :message="form.errors['items' as keyof typeof form.errors]"
                :tabindex="
                    form.errors['items' as keyof typeof form.errors]
                        ? -1
                        : undefined
                "
                :data-error-focus="
                    form.errors['items' as keyof typeof form.errors]
                        ? ''
                        : undefined
                "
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
                    :aria-invalid="form.errors.workshop ? 'true' : undefined"
                    :aria-describedby="
                        form.errors.workshop
                            ? 'record-workshop-error'
                            : undefined
                    "
                />
                <InputError
                    id="record-workshop-error"
                    :message="form.errors.workshop"
                />
            </div>
            <div class="grid gap-2">
                <Label for="record-total">{{ $t('Total cost (RM)') }}</Label>
                <Input
                    id="record-total"
                    v-model="form.total_cost"
                    inputmode="decimal"
                    autocomplete="off"
                    class="h-11"
                    :aria-invalid="form.errors.total_cost ? 'true' : undefined"
                    :aria-describedby="
                        form.errors.total_cost
                            ? 'record-total-error'
                            : undefined
                    "
                />
                <InputError
                    id="record-total-error"
                    :message="form.errors.total_cost"
                />
            </div>
            <div class="grid gap-2 sm:col-span-2">
                <Label for="record-notes">{{ $t('Notes') }}</Label>
                <Input
                    id="record-notes"
                    v-model="form.notes"
                    maxlength="1000"
                    class="h-11"
                    :aria-invalid="form.errors.notes ? 'true' : undefined"
                    :aria-describedby="
                        form.errors.notes ? 'record-notes-error' : undefined
                    "
                />
                <InputError
                    id="record-notes-error"
                    :message="form.errors.notes"
                />
            </div>
        </div>

        <FormActions>
            <SaveButton :state="save.state.value" class="h-11" />
        </FormActions>
    </form>
</template>

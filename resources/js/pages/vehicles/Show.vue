<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { MoreVertical, Trash2 } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import OdometerReadingController from '@/actions/App/Modules/Vehicles/Http/Controllers/OdometerReadingController';
import VehicleController, {
    index,
} from '@/actions/App/Modules/Vehicles/Http/Controllers/VehicleController';
import ThumbZoneAction from '@/components/motion/ThumbZoneAction.vue';
import OdometerForm from '@/components/vehicles/OdometerForm.vue';
import ScheduleManager from '@/components/vehicles/ScheduleManager.vue';
import ServiceHistory from '@/components/vehicles/ServiceHistory.vue';
import ServiceRecordForm from '@/components/vehicles/ServiceRecordForm.vue';
import ServiceStatusBadge from '@/components/vehicles/ServiceStatusBadge.vue';
import UpcomingServiceList from '@/components/vehicles/UpcomingServiceList.vue';
import VehicleForm from '@/components/vehicles/VehicleForm.vue';
import VehicleSheet from '@/components/vehicles/VehicleSheet.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useConfirm } from '@/composables/useConfirm';
import { formatDate, formatKm } from '@/lib/format';
import type {
    OdometerReading,
    Paginated,
    ServiceRecord,
    ServiceType,
    UpcomingService,
    Vehicle,
} from '@/types/vehicles';

const props = defineProps<{
    vehicle: Vehicle;
    upcoming: UpcomingService[];
    records: Paginated<ServiceRecord>;
    readings: OdometerReading[];
    serviceTypes: ServiceType[];
    today: string;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Car', href: index() }] },
});

const page = usePage();
const locale = computed(() => page.props.locale as string);
const { confirm } = useConfirm();

const editingCar = ref(false);
const managing = ref(false);

// The service sheet: a new record (optionally with services pre-checked) or an edit.
const recordOpen = ref(false);
const editingRecord = ref<ServiceRecord | undefined>();
const preselect = ref<number[]>([]);
const recordKey = ref(0);
const trackedIds = computed(() => props.upcoming.map((s) => s.serviceTypeId));

function logService(serviceTypeIds: number[] = []) {
    editingRecord.value = undefined;
    preselect.value = serviceTypeIds;
    recordKey.value++;
    recordOpen.value = true;
}

function editRecord(record: ServiceRecord) {
    editingRecord.value = record;
    preselect.value = [];
    recordKey.value++;
    recordOpen.value = true;
}

async function deleteCar() {
    const ok = await confirm({
        title: trans('Delete :name and its whole service history?', {
            name: props.vehicle.name,
        }),
        text: trans('This cannot be undone.'),
        confirmText: trans('Delete'),
        cancelText: trans('Cancel'),
        danger: true,
    });

    if (ok) {
        router.delete(VehicleController.destroy.url(props.vehicle.id));
    }
}

async function deleteReading(reading: OdometerReading) {
    const ok = await confirm({
        title: trans('Delete this reading?'),
        text: `${formatKm(reading.km, locale.value)} · ${formatDate(reading.readOn, locale.value)}`,
        confirmText: trans('Delete'),
        cancelText: trans('Cancel'),
        danger: true,
    });

    if (ok) {
        router.delete(
            OdometerReadingController.destroy.url([
                props.vehicle.id,
                reading.id,
            ]),
            { preserveScroll: true },
        );
    }
}
</script>

<template>
    <Head :title="vehicle.name" />

    <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6 p-4">
        <header class="flex items-start gap-3">
            <div class="min-w-0 flex-1 space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-semibold">{{ vehicle.name }}</h1>
                    <ServiceStatusBadge :status="vehicle.status" />
                </div>
                <p class="text-sm text-muted-foreground">
                    <span v-if="vehicle.plate">{{ vehicle.plate }} · </span>
                    <span v-if="vehicle.make || vehicle.model">
                        {{
                            [vehicle.make, vehicle.model, vehicle.year]
                                .filter(Boolean)
                                .join(' ')
                        }}
                        ·
                    </span>
                    <span class="whitespace-nowrap">{{
                        formatKm(vehicle.currentKm, locale)
                    }}</span>
                    <span
                        v-if="vehicle.kmPerDay !== null"
                        class="whitespace-nowrap"
                    >
                        ·
                        {{
                            $t(':km a day', {
                                km: formatKm(vehicle.kmPerDay, locale),
                            })
                        }}
                    </span>
                </p>
            </div>
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-11"
                        :aria-label="$t('Car options')"
                    >
                        <MoreVertical />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem @select="editingCar = true">{{
                        $t('Edit car')
                    }}</DropdownMenuItem>
                    <DropdownMenuItem @select="managing = true">{{
                        $t('Manage schedule')
                    }}</DropdownMenuItem>
                    <DropdownMenuItem
                        variant="destructive"
                        @select="deleteCar"
                        >{{ $t('Delete car') }}</DropdownMenuItem
                    >
                </DropdownMenuContent>
            </DropdownMenu>
        </header>

        <Card>
            <CardHeader>
                <CardTitle>{{ $t('Update odometer') }}</CardTitle>
            </CardHeader>
            <CardContent>
                <OdometerForm :vehicle-id="vehicle.id" :today="today" />
            </CardContent>
        </Card>

        <section aria-labelledby="upcoming-title" class="space-y-3">
            <div class="flex items-center justify-between gap-2">
                <h2 id="upcoming-title" class="text-lg font-semibold">
                    {{ $t('What is due') }}
                </h2>
                <Button variant="ghost" class="h-11" @click="managing = true">
                    {{ $t('Manage schedule') }}
                </Button>
            </div>
            <UpcomingServiceList
                :services="upcoming"
                @log-service="(id) => logService([id])"
            />
        </section>

        <section aria-labelledby="history-title" class="space-y-3">
            <div class="flex items-center justify-between gap-2">
                <h2 id="history-title" class="text-lg font-semibold">
                    {{ $t('Service history') }}
                </h2>
                <Button class="h-11 max-md:hidden" @click="logService()">{{
                    $t('Log service')
                }}</Button>
            </div>
            <ServiceHistory
                :vehicle-id="vehicle.id"
                :records="records"
                @edit="editRecord"
            />
        </section>

        <details v-if="readings.length > 0" class="rounded-xl border">
            <summary
                class="flex min-h-11 cursor-pointer items-center px-3 font-medium"
            >
                {{ $t('Odometer history') }}
            </summary>
            <ul class="divide-y border-t">
                <li
                    v-for="reading in readings"
                    :key="reading.id"
                    class="flex items-center gap-2 p-2 pl-3"
                >
                    <span class="flex-1">
                        {{ formatKm(reading.km, locale) }}
                        <span class="text-sm text-muted-foreground"
                            >· {{ formatDate(reading.readOn, locale) }}</span
                        >
                    </span>
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-11"
                        :aria-label="
                            $t('Delete reading of :date', {
                                date: formatDate(reading.readOn, locale),
                            })
                        "
                        @click="deleteReading(reading)"
                    >
                        <Trash2 />
                    </Button>
                </li>
            </ul>
        </details>

        <ThumbZoneAction>
            <Button class="h-12 w-full text-base" @click="logService()">{{
                $t('Log service')
            }}</Button>
        </ThumbZoneAction>

        <VehicleSheet
            v-model:open="recordOpen"
            :title="
                editingRecord ? trans('Edit service') : trans('Log service')
            "
            :description="trans('Pick the services done; costs are optional.')"
            focus="record-km"
        >
            <ServiceRecordForm
                :key="recordKey"
                :vehicle-id="vehicle.id"
                :today="today"
                :service-types="serviceTypes"
                :tracked-ids="trackedIds"
                :record="editingRecord"
                :preselect="preselect"
                @saved="recordOpen = false"
            />
        </VehicleSheet>

        <VehicleSheet
            v-model:open="editingCar"
            :title="trans('Edit car')"
            :description="trans('Change the name, make, model, year or plate.')"
            focus="edit-car-name"
        >
            <VehicleForm
                id-prefix="edit-car"
                :vehicle="vehicle"
                @saved="editingCar = false"
            />
        </VehicleSheet>

        <VehicleSheet
            v-model:open="managing"
            :title="trans('Manage schedule')"
            :description="
                trans('Choose which services this car tracks, and how often.')
            "
        >
            <ScheduleManager
                :vehicle-id="vehicle.id"
                :tracked="upcoming"
                :service-types="serviceTypes"
            />
        </VehicleSheet>
    </div>
</template>

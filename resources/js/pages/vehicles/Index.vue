<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ChevronRight, Plus } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import VehicleController, {
    index,
} from '@/actions/App/Modules/Vehicles/Http/Controllers/VehicleController';
import ThumbZoneAction from '@/components/motion/ThumbZoneAction.vue';
import RoadTaxBadge from '@/components/vehicles/RoadTaxBadge.vue';
import ServiceStatusBadge from '@/components/vehicles/ServiceStatusBadge.vue';
import VehicleForm from '@/components/vehicles/VehicleForm.vue';
import VehicleSheet from '@/components/vehicles/VehicleSheet.vue';
import { Button } from '@/components/ui/button';
import { formatKm } from '@/lib/format';
import { dueText } from '@/lib/vehicles';
import type { Vehicle } from '@/types/vehicles';

defineProps<{ vehicles: Vehicle[]; today: string }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Car', href: index() }] },
});

const page = usePage();
const locale = computed(() => page.props.locale as string);
const adding = ref(false);
</script>

<template>
    <Head :title="$t('Car')" />

    <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6 p-4">
        <div class="flex items-center justify-between gap-2">
            <h1 class="text-2xl font-semibold">{{ $t('Car') }}</h1>
            <Button
                v-if="vehicles.length > 0"
                class="h-11 max-md:hidden"
                @click="adding = true"
            >
                <Plus />
                {{ $t('Add car') }}
            </Button>
        </div>

        <div
            v-if="vehicles.length === 0"
            class="flex flex-col items-center gap-4 rounded-xl border border-dashed p-8 text-center"
        >
            <p class="text-muted-foreground">
                {{ $t('Add your car to see what service is due next.') }}
            </p>
            <Button class="h-11" @click="adding = true">
                {{ $t('Add your first car') }}
            </Button>
        </div>

        <ul v-else class="grid gap-3">
            <li v-for="vehicle in vehicles" :key="vehicle.id">
                <Link
                    :href="VehicleController.show(vehicle.id)"
                    prefetch
                    class="flex items-center gap-3 rounded-2xl border bg-card p-4 outline-none hover:bg-accent/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                    :data-vehicle-id="vehicle.id"
                >
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-lg font-semibold">{{
                                vehicle.name
                            }}</span>
                            <span
                                v-if="vehicle.plate"
                                class="text-sm text-muted-foreground"
                            >
                                {{ vehicle.plate }}
                            </span>
                        </div>
                        <p class="text-sm text-muted-foreground">
                            {{ formatKm(vehicle.currentKm, locale) }}
                        </p>
                        <p v-if="vehicle.next" class="text-sm">
                            {{ vehicle.next.name }}:
                            {{ dueText(vehicle.next, locale) }}
                        </p>
                        <p v-else class="text-sm text-muted-foreground">
                            {{ $t('Log a service to see what is due.') }}
                        </p>
                        <RoadTaxBadge
                            v-if="
                                vehicle.roadTax.status === 'expiring_soon' ||
                                vehicle.roadTax.status === 'expired'
                            "
                            :road-tax="vehicle.roadTax"
                        />
                    </div>
                    <ServiceStatusBadge :status="vehicle.status" />
                    <ChevronRight
                        class="size-5 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                </Link>
            </li>
        </ul>

        <ThumbZoneAction :visible="vehicles.length > 0">
            <Button
                class="h-12 w-full rounded-xl text-base"
                @click="adding = true"
            >
                {{ $t('Add car') }}
            </Button>
        </ThumbZoneAction>

        <VehicleSheet
            v-model:open="adding"
            :title="trans('Add car')"
            :description="trans('A name and the odometer are enough to start.')"
            focus="new-car-name"
        >
            <VehicleForm id-prefix="new-car" @saved="adding = false" />
        </VehicleSheet>
    </div>
</template>

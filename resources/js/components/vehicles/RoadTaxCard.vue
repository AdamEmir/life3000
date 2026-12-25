<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import RoadTaxBadge from '@/components/vehicles/RoadTaxBadge.vue';
import RoadTaxForm from '@/components/vehicles/RoadTaxForm.vue';
import VehicleSheet from '@/components/vehicles/VehicleSheet.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDate } from '@/lib/format';
import { renewalDate } from '@/lib/vehicles';
import type { RoadTax } from '@/types/vehicles';

/**
 * The car page's "Road tax" card: the expiry date with its status badge and a "Renewed" button that opens a sheet
 * pre-filled with the old date plus a year. Without a date it invites adding one.
 */
const props = defineProps<{ vehicleId: number; roadTax: RoadTax }>();

const page = usePage();
const locale = computed(() => page.props.locale as string);
const open = ref(false);
const formKey = ref(0);

const initial = computed(() =>
    props.roadTax.expiresOn ? renewalDate(props.roadTax.expiresOn) : '',
);

function show() {
    formKey.value++;
    open.value = true;
}
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle>{{ $t('Road tax') }}</CardTitle>
        </CardHeader>
        <CardContent class="space-y-3">
            <template v-if="roadTax.expiresOn">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <p class="min-w-0 text-lg font-semibold">
                        {{ formatDate(roadTax.expiresOn, locale) }}
                    </p>
                    <RoadTaxBadge :road-tax="roadTax" />
                </div>
                <p
                    v-if="roadTax.daysLeft !== null && roadTax.daysLeft < -30"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('Renewed already? Update the date.') }}
                </p>
                <div class="flex justify-end">
                    <Button class="h-11" @click="show">{{
                        $t('Renewed')
                    }}</Button>
                </div>
            </template>
            <template v-else>
                <p class="text-sm text-muted-foreground">
                    {{ $t('Add your road tax expiry date to get reminders.') }}
                </p>
                <div class="flex justify-end">
                    <Button class="h-11" @click="show">{{
                        $t('Add date')
                    }}</Button>
                </div>
            </template>
        </CardContent>
    </Card>

    <VehicleSheet
        v-model:open="open"
        :title="trans('Road tax date')"
        :description="
            trans(
                'Enter the date your road tax runs out. You can change it any time.',
            )
        "
        focus="road-tax-date"
    >
        <RoadTaxForm
            :key="formKey"
            :vehicle-id="vehicleId"
            :initial="initial"
            @saved="open = false"
        />
    </VehicleSheet>
</template>

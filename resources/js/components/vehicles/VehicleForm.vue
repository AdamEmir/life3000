<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import VehicleController from '@/actions/App/Modules/Vehicles/Http/Controllers/VehicleController';
import FormActions from '@/components/FormActions.vue';
import InputError from '@/components/InputError.vue';
import SaveButton from '@/components/SaveButton.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useSaveState } from '@/composables/useSaveState';
import { focusFirstError } from '@/lib/focusFirstError';
import type { Vehicle } from '@/types/vehicles';

/** Add a car (name + odometer up front; make, model, year and plate behind "More"), or edit one. */
const props = defineProps<{ vehicle?: Vehicle; idPrefix: string }>();
const emit = defineEmits<{ saved: [] }>();

const form = useForm({
    name: props.vehicle?.name ?? '',
    odometer_km: '',
    make: props.vehicle?.make ?? '',
    model: props.vehicle?.model ?? '',
    year: props.vehicle?.year ? String(props.vehicle.year) : '',
    plate: props.vehicle?.plate ?? '',
    road_tax_expires_on: props.vehicle?.roadTax.expiresOn ?? '',
});

const showMore = ref(Boolean(props.vehicle));
const save = useSaveState();
const root = ref<HTMLElement | null>(null);
const moreFields = ['make', 'model', 'year', 'plate', 'road_tax_expires_on'];

function submit() {
    const options = {
        preserveScroll: true,
        onStart: save.start,
        onSuccess: () => {
            save.succeed();
            emit('saved');
        },
        onError: (errors: Record<string, string>) => {
            if (moreFields.some((field) => field in errors)) {
                showMore.value = true;
            }

            void focusFirstError(root.value);
        },
        onFinish: save.finish,
    };

    if (props.vehicle) {
        form.transform(({ odometer_km: _km, ...data }) => data).submit(
            VehicleController.update(props.vehicle.id),
            options,
        );
    } else {
        form.submit(VehicleController.store(), options);
    }
}
</script>

<template>
    <form ref="root" class="space-y-4" @submit.prevent="submit">
        <div class="grid gap-2">
            <Label :for="`${idPrefix}-name`">{{ $t('Name') }}</Label>
            <Input
                :id="`${idPrefix}-name`"
                v-model="form.name"
                maxlength="60"
                class="h-11"
                :placeholder="$t('e.g. Myvi')"
                required
                :aria-invalid="form.errors.name ? 'true' : undefined"
                :aria-describedby="
                    form.errors.name ? `${idPrefix}-name-error` : undefined
                "
            />
            <InputError
                :id="`${idPrefix}-name-error`"
                :message="form.errors.name"
            />
        </div>

        <div v-if="!vehicle" class="grid gap-2">
            <Label :for="`${idPrefix}-km`">{{ $t('Odometer (km)') }}</Label>
            <Input
                :id="`${idPrefix}-km`"
                v-model="form.odometer_km"
                inputmode="numeric"
                autocomplete="off"
                class="h-11"
                required
                :aria-invalid="form.errors.odometer_km ? 'true' : undefined"
                :aria-describedby="
                    form.errors.odometer_km ? `${idPrefix}-km-error` : undefined
                "
            />
            <InputError
                :id="`${idPrefix}-km-error`"
                :message="form.errors.odometer_km"
            />
        </div>

        <Button
            v-if="!vehicle"
            type="button"
            variant="ghost"
            class="h-11 px-3"
            :aria-expanded="showMore"
            :aria-controls="`${idPrefix}-more`"
            @click="showMore = !showMore"
        >
            {{ showMore ? $t('Less') : $t('More') }}
        </Button>

        <div
            v-show="showMore"
            :id="`${idPrefix}-more`"
            class="grid gap-4 sm:grid-cols-2"
        >
            <div class="grid gap-2">
                <Label :for="`${idPrefix}-make`">{{ $t('Make') }}</Label>
                <Input
                    :id="`${idPrefix}-make`"
                    v-model="form.make"
                    maxlength="40"
                    class="h-11"
                    :aria-invalid="form.errors.make ? 'true' : undefined"
                    :aria-describedby="
                        form.errors.make ? `${idPrefix}-make-error` : undefined
                    "
                />
                <InputError
                    :id="`${idPrefix}-make-error`"
                    :message="form.errors.make"
                />
            </div>
            <div class="grid gap-2">
                <Label :for="`${idPrefix}-model`">{{ $t('Model') }}</Label>
                <Input
                    :id="`${idPrefix}-model`"
                    v-model="form.model"
                    maxlength="40"
                    class="h-11"
                    :aria-invalid="form.errors.model ? 'true' : undefined"
                    :aria-describedby="
                        form.errors.model
                            ? `${idPrefix}-model-error`
                            : undefined
                    "
                />
                <InputError
                    :id="`${idPrefix}-model-error`"
                    :message="form.errors.model"
                />
            </div>
            <div class="grid gap-2">
                <Label :for="`${idPrefix}-year`">{{ $t('Year') }}</Label>
                <Input
                    :id="`${idPrefix}-year`"
                    v-model="form.year"
                    inputmode="numeric"
                    autocomplete="off"
                    class="h-11"
                    :aria-invalid="form.errors.year ? 'true' : undefined"
                    :aria-describedby="
                        form.errors.year ? `${idPrefix}-year-error` : undefined
                    "
                />
                <InputError
                    :id="`${idPrefix}-year-error`"
                    :message="form.errors.year"
                />
            </div>
            <div class="grid gap-2">
                <Label :for="`${idPrefix}-plate`">{{
                    $t('Plate number')
                }}</Label>
                <Input
                    :id="`${idPrefix}-plate`"
                    v-model="form.plate"
                    maxlength="15"
                    autocapitalize="characters"
                    class="h-11"
                    :aria-invalid="form.errors.plate ? 'true' : undefined"
                    :aria-describedby="
                        form.errors.plate
                            ? `${idPrefix}-plate-error`
                            : undefined
                    "
                />
                <InputError
                    :id="`${idPrefix}-plate-error`"
                    :message="form.errors.plate"
                />
            </div>
            <div class="grid gap-2 sm:col-span-2">
                <Label :for="`${idPrefix}-road-tax`">{{
                    $t('Road tax expires on')
                }}</Label>
                <Input
                    :id="`${idPrefix}-road-tax`"
                    v-model="form.road_tax_expires_on"
                    type="date"
                    class="h-11"
                    :aria-invalid="
                        form.errors.road_tax_expires_on ? 'true' : undefined
                    "
                    :aria-describedby="
                        form.errors.road_tax_expires_on
                            ? `${idPrefix}-road-tax-error ${idPrefix}-road-tax-help`
                            : `${idPrefix}-road-tax-help`
                    "
                />
                <p
                    :id="`${idPrefix}-road-tax-help`"
                    class="text-sm text-muted-foreground"
                >
                    {{
                        $t(
                            "We'll remind you 30 and 7 days before, on the day, and once after.",
                        )
                    }}
                </p>
                <InputError
                    :id="`${idPrefix}-road-tax-error`"
                    :message="form.errors.road_tax_expires_on"
                />
            </div>
        </div>

        <FormActions>
            <SaveButton :state="save.state.value" class="h-11" />
        </FormActions>
    </form>
</template>

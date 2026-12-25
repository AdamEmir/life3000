<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import RoadTaxController from '@/actions/App/Modules/Vehicles/Http/Controllers/RoadTaxController';
import FormActions from '@/components/FormActions.vue';
import InputError from '@/components/InputError.vue';
import SaveButton from '@/components/SaveButton.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useSaveState } from '@/composables/useSaveState';
import { focusFirstError } from '@/lib/focusFirstError';

/** One date input: when the car's road tax runs out. `initial` pre-fills it (the renewal date, or empty). */
const props = defineProps<{ vehicleId: number; initial: string }>();
const emit = defineEmits<{ saved: [] }>();

const form = useForm({ road_tax_expires_on: props.initial });
const save = useSaveState();
const root = ref<HTMLElement | null>(null);

function submit() {
    form.submit(RoadTaxController.update(props.vehicleId), {
        preserveScroll: true,
        onStart: save.start,
        onSuccess: () => {
            save.succeed();
            emit('saved');
        },
        onError: () => void focusFirstError(root.value),
        onFinish: save.finish,
    });
}
</script>

<template>
    <form ref="root" class="space-y-4" @submit.prevent="submit">
        <div class="grid gap-2">
            <Label for="road-tax-date">{{ $t('Road tax expires on') }}</Label>
            <Input
                id="road-tax-date"
                v-model="form.road_tax_expires_on"
                type="date"
                class="h-11"
                required
                :aria-invalid="
                    form.errors.road_tax_expires_on ? 'true' : undefined
                "
                :aria-describedby="
                    form.errors.road_tax_expires_on
                        ? 'road-tax-date-error'
                        : undefined
                "
            />
            <InputError
                id="road-tax-date-error"
                :message="form.errors.road_tax_expires_on"
            />
        </div>
        <FormActions>
            <SaveButton :state="save.state.value" class="h-11" />
        </FormActions>
    </form>
</template>

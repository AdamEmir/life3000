<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import OdometerReadingController from '@/actions/App/Modules/Vehicles/Http/Controllers/OdometerReadingController';
import FormActions from '@/components/FormActions.vue';
import InputError from '@/components/InputError.vue';
import SaveButton from '@/components/SaveButton.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useSaveState } from '@/composables/useSaveState';
import { focusFirstError } from '@/lib/focusFirstError';

/** Quick odometer update: km first, the date defaults to today. Same-day saves replace that day's reading. */
const props = defineProps<{ vehicleId: number; today: string }>();
const emit = defineEmits<{ saved: [] }>();

const form = useForm({ km: '', read_on: props.today });
const save = useSaveState();
const root = ref<HTMLElement | null>(null);

function submit() {
    form.submit(OdometerReadingController.store(props.vehicleId), {
        preserveScroll: true,
        onStart: save.start,
        onSuccess: () => {
            save.succeed();
            form.reset();
            emit('saved');
        },
        onError: () => void focusFirstError(root.value),
        onFinish: save.finish,
    });
}
</script>

<template>
    <form
        ref="root"
        class="grid gap-4 sm:grid-cols-[1fr_auto_auto] sm:items-start"
        @submit.prevent="submit"
    >
        <div class="grid gap-2">
            <Label for="odometer-km">{{ $t('Odometer (km)') }}</Label>
            <Input
                id="odometer-km"
                v-model="form.km"
                inputmode="numeric"
                autocomplete="off"
                class="h-11 text-lg"
                required
                :aria-invalid="form.errors.km ? 'true' : undefined"
                :aria-describedby="
                    form.errors.km ? 'odometer-km-error' : undefined
                "
            />
            <InputError id="odometer-km-error" :message="form.errors.km" />
        </div>
        <div class="grid gap-2">
            <Label for="odometer-date">{{ $t('Date') }}</Label>
            <Input
                id="odometer-date"
                v-model="form.read_on"
                type="date"
                :max="today"
                class="h-11"
                required
                :aria-invalid="form.errors.read_on ? 'true' : undefined"
                :aria-describedby="
                    form.errors.read_on ? 'odometer-date-error' : undefined
                "
            />
            <InputError
                id="odometer-date-error"
                :message="form.errors.read_on"
            />
        </div>
        <FormActions class="sm:mt-[1.375rem]">
            <SaveButton :state="save.state.value" class="h-11" />
        </FormActions>
    </form>
</template>

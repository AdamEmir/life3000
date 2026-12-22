<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import OdometerReadingController from '@/actions/App/Modules/Vehicles/Http/Controllers/OdometerReadingController';
import InputError from '@/components/InputError.vue';
import SaveButton from '@/components/SaveButton.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useSaveState } from '@/composables/useSaveState';

/** Quick odometer update: km first, the date defaults to today. Same-day saves replace that day's reading. */
const props = defineProps<{ vehicleId: number; today: string }>();
const emit = defineEmits<{ saved: [] }>();

const form = useForm({ km: '', read_on: props.today });
const save = useSaveState();

function submit() {
    form.submit(OdometerReadingController.store(props.vehicleId), {
        preserveScroll: true,
        onStart: save.start,
        onSuccess: () => {
            save.succeed();
            form.reset();
            emit('saved');
        },
        onFinish: save.finish,
    });
}
</script>

<template>
    <form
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
            />
            <InputError :message="form.errors.km" />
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
            />
            <InputError :message="form.errors.read_on" />
        </div>
        <SaveButton
            :state="save.state.value"
            class="h-11 w-full sm:mt-[1.375rem] sm:w-auto"
        />
    </form>
</template>

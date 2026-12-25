<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import BodyProfileController from '@/actions/App/Modules/Profile/Http/Controllers/BodyProfileController';
import FormActions from '@/components/FormActions.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import SaveButton from '@/components/SaveButton.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { focusFirstError } from '@/lib/focusFirstError';
import { pulse } from '@/composables/usePulse';
import { useSaveState } from '@/composables/useSaveState';
import { edit } from '@/routes/profile/body';
import type { LatestWeight } from '@/types/weight';

/** As serialised by App\Modules\Profile\Data\ProfileData (props are camelCase, posted form fields snake_case). */
type BodyProfile = {
    heightCm: number;
    sex: string;
    birthDate: string;
    activityLevel: string;
    goal: string;
    goalWeightKg: number | null;
    targetKcal: number;
    targetProteinG: number;
    targetCarbsG: number;
    targetFatG: number;
    waterGoalMl: number | null;
};

const props = defineProps<{
    profile: BodyProfile | null;
    latestWeight: LatestWeight | null;
    sexes: string[];
    activityLevels: string[];
    goals: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Body & targets',
                href: edit(),
            },
        ],
    },
});

// Reka selects copy their option text on first render. The language files load
// just after the first render, so remount the selects once Malay arrives.
const selectKey = computed(() => trans('Male'));

const sexLabels: Record<string, string> = {
    male: 'Male',
    female: 'Female',
};

const activityLabels: Record<string, string> = {
    sedentary: 'Sedentary (little or no exercise)',
    light: 'Lightly active (exercise 1–3 days a week)',
    moderate: 'Moderately active (exercise 3–5 days a week)',
    active: 'Active (hard exercise 6–7 days a week)',
    very_active: 'Very active (physical job or training twice a day)',
};

const goalLabels: Record<string, string> = {
    lose: 'Lose weight',
    maintain: 'Maintain weight',
    gain: 'Gain weight',
};

// `name` is the posted form field (snake_case); `prop` is the matching camelCase key on the profile prop.
const targetFields = [
    { name: 'target_kcal', prop: 'targetKcal', label: 'Calories (kcal)' },
    { name: 'target_protein_g', prop: 'targetProteinG', label: 'Protein (g)' },
    { name: 'target_carbs_g', prop: 'targetCarbsG', label: 'Carbs (g)' },
    { name: 'target_fat_g', prop: 'targetFatG', label: 'Fat (g)' },
] as const;

function targetsFromProfile(profile: BodyProfile | null) {
    return Object.fromEntries(
        targetFields.map(({ name, prop }) => [
            name,
            profile ? String(profile[prop]) : '',
        ]),
    ) as Record<string, string>;
}

const targets = ref<Record<string, string>>(targetsFromProfile(props.profile));

// After a successful save Inertia redirects back and re-renders this same component with a new `profile` prop
// (setup does not run again). Re-sync the v-model target fields, and re-key the <Form> below so its
// uncontrolled `default-value` inputs and selects are rebuilt from the stored values. A failed save (422)
// leaves `profile` unchanged, so the user's typed input is kept.
watch(
    () => props.profile,
    (profile) => {
        targets.value = targetsFromProfile(profile);
    },
);

const formKey = computed(() => JSON.stringify(props.profile));

const form = ref<{ submit: () => void; $el: HTMLElement } | null>(null);

// Empty targets are calculated on the server, so clearing them and submitting is the "recalculate" action.
async function recalculate() {
    for (const { name } of targetFields) {
        targets.value[name] = '';
    }

    await nextTick();
    form.value?.submit();
}

// Save confirmation: the Save icon goes spinner -> check and the settings block pulses. Both live outside the
// re-keyed <Form>, so they survive the re-render after the save.
const save = useSaveState();
const card = useTemplateRef<HTMLElement>('card');

function onSaved() {
    save.succeed();
    pulse(card.value);
}
</script>

<template>
    <Head :title="$t('Body & targets')" />

    <h1 class="sr-only">{{ $t('Body & targets') }}</h1>

    <!-- A tall block: a softer pulse scale, so its edges do not jump. -->
    <div ref="card" class="space-y-6 rounded-xl" style="--pulse-scale: 1.01">
        <Heading
            variant="small"
            :title="$t('Body & targets')"
            :description="
                $t(
                    'Set your height, age and goal to get daily calorie and macro targets',
                )
            "
        />

        <Form
            :key="formKey"
            ref="form"
            v-bind="BodyProfileController.update.form()"
            :options="{ preserveScroll: true }"
            class="space-y-6"
            v-slot="{ errors, processing }"
            @start="save.start"
            @error="focusFirstError(form?.$el)"
            @success="onSaved"
            @finish="save.finish"
        >
            <div class="grid gap-2">
                <Label for="height_cm">{{ $t('Height (cm)') }}</Label>
                <Input
                    id="height_cm"
                    name="height_cm"
                    inputmode="numeric"
                    autocomplete="off"
                    :default-value="profile?.heightCm"
                    required
                    :aria-invalid="errors.height_cm ? 'true' : undefined"
                    :aria-describedby="
                        errors.height_cm ? 'height_cm-error' : undefined
                    "
                />
                <InputError id="height_cm-error" :message="errors.height_cm" />
            </div>

            <div class="grid gap-2">
                <Label for="sex">{{ $t('Sex') }}</Label>
                <Select
                    :key="selectKey"
                    name="sex"
                    :default-value="profile?.sex"
                >
                    <SelectTrigger
                        id="sex"
                        class="w-full"
                        :aria-invalid="errors.sex ? 'true' : undefined"
                        :aria-describedby="errors.sex ? 'sex-error' : undefined"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="sex in sexes"
                            :key="sex"
                            :value="sex"
                        >
                            {{ $t(sexLabels[sex]) }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <InputError id="sex-error" :message="errors.sex" />
            </div>

            <div class="grid gap-2">
                <Label for="birth_date">{{ $t('Date of birth') }}</Label>
                <Input
                    id="birth_date"
                    name="birth_date"
                    type="date"
                    :default-value="profile?.birthDate"
                    required
                    :aria-invalid="errors.birth_date ? 'true' : undefined"
                    :aria-describedby="
                        errors.birth_date ? 'birth_date-error' : undefined
                    "
                />
                <InputError
                    id="birth_date-error"
                    :message="errors.birth_date"
                />
            </div>

            <div class="grid gap-2">
                <Label for="activity_level">{{ $t('Activity level') }}</Label>
                <Select
                    :key="selectKey"
                    name="activity_level"
                    :default-value="profile?.activityLevel"
                >
                    <SelectTrigger
                        id="activity_level"
                        class="w-full"
                        :aria-invalid="
                            errors.activity_level ? 'true' : undefined
                        "
                        :aria-describedby="
                            errors.activity_level
                                ? 'activity_level-error'
                                : undefined
                        "
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="level in activityLevels"
                            :key="level"
                            :value="level"
                        >
                            {{ $t(activityLabels[level]) }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <InputError
                    id="activity_level-error"
                    :message="errors.activity_level"
                />
            </div>

            <div class="grid gap-2">
                <Label for="goal">{{ $t('Goal') }}</Label>
                <Select
                    :key="selectKey"
                    name="goal"
                    :default-value="profile?.goal"
                >
                    <SelectTrigger
                        id="goal"
                        class="w-full"
                        :aria-invalid="errors.goal ? 'true' : undefined"
                        :aria-describedby="
                            errors.goal ? 'goal-error' : undefined
                        "
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="goal in goals"
                            :key="goal"
                            :value="goal"
                        >
                            {{ $t(goalLabels[goal]) }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <InputError id="goal-error" :message="errors.goal" />
            </div>

            <div class="grid gap-2">
                <Label for="goal_weight_kg">{{ $t('Goal weight (kg)') }}</Label>
                <Input
                    id="goal_weight_kg"
                    name="goal_weight_kg"
                    inputmode="decimal"
                    autocomplete="off"
                    :default-value="profile?.goalWeightKg ?? ''"
                    :aria-invalid="errors.goal_weight_kg ? 'true' : undefined"
                    :aria-describedby="
                        errors.goal_weight_kg
                            ? 'goal_weight_kg-error'
                            : undefined
                    "
                />
                <InputError
                    id="goal_weight_kg-error"
                    :message="errors.goal_weight_kg"
                />
            </div>

            <div class="grid gap-2">
                <Label for="current_weight_kg">
                    {{ $t('Current weight (kg)') }}
                </Label>
                <Input
                    id="current_weight_kg"
                    name="current_weight_kg"
                    inputmode="decimal"
                    autocomplete="off"
                    :placeholder="latestWeight?.weightKg.toString()"
                    :aria-invalid="
                        errors.current_weight_kg ? 'true' : undefined
                    "
                    :aria-describedby="
                        errors.current_weight_kg
                            ? 'current_weight_kg-error'
                            : undefined
                    "
                />
                <InputError
                    id="current_weight_kg-error"
                    :message="errors.current_weight_kg"
                />
            </div>

            <fieldset class="grid gap-4">
                <legend class="text-sm font-medium">
                    {{ $t('Daily targets') }}
                </legend>
                <p class="text-sm text-muted-foreground">
                    {{
                        $t(
                            'Leave the targets empty to have them calculated from your stats, or type your own.',
                        )
                    }}
                </p>

                <div
                    v-for="field in targetFields"
                    :key="field.name"
                    class="grid gap-2"
                >
                    <Label :for="field.name">{{ $t(field.label) }}</Label>
                    <Input
                        :id="field.name"
                        v-model="targets[field.name]"
                        :name="field.name"
                        inputmode="numeric"
                        autocomplete="off"
                        :aria-invalid="errors[field.name] ? 'true' : undefined"
                        :aria-describedby="
                            errors[field.name]
                                ? `${field.name}-error`
                                : undefined
                        "
                    />
                    <InputError
                        :id="`${field.name}-error`"
                        :message="errors[field.name]"
                    />
                </div>
            </fieldset>

            <div class="grid gap-2">
                <Label for="water_goal_ml">{{ $t('Daily water (ml)') }}</Label>
                <Input
                    id="water_goal_ml"
                    name="water_goal_ml"
                    inputmode="numeric"
                    step="250"
                    autocomplete="off"
                    :default-value="profile?.waterGoalMl ?? ''"
                    :aria-invalid="errors.water_goal_ml ? 'true' : undefined"
                    :aria-describedby="
                        errors.water_goal_ml
                            ? 'water_goal_ml-help water_goal_ml-error'
                            : 'water_goal_ml-help'
                    "
                />
                <p
                    id="water_goal_ml-help"
                    class="text-sm text-muted-foreground"
                >
                    {{
                        $t(
                            'Leave blank to use 35 ml per kg of your latest weight. 500 to 6,000 ml, in steps of 250.',
                        )
                    }}
                </p>
                <InputError
                    id="water_goal_ml-error"
                    :message="errors.water_goal_ml"
                />
            </div>

            <FormActions>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="processing"
                    data-test="recalculate-targets-button"
                    @click="recalculate"
                >
                    {{ $t('Recalculate') }}
                </Button>
                <SaveButton
                    :state="save.state.value"
                    :disabled="processing"
                    data-test="update-body-button"
                />
            </FormActions>
        </Form>
    </div>
</template>

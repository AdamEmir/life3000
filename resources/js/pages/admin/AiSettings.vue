<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import AiSettingRow from '@/components/admin/AiSettingRow.vue';
import type { AiSetting } from '@/components/admin/AiSettingRow.vue';
import Heading from '@/components/Heading.vue';

const props = defineProps<{
    settings: AiSetting[];
    efforts: string[];
}>();

type Kind = 'switch' | 'effort' | 'seconds' | 'integer' | 'decimal' | 'text';
type Row = { key: string; label: string; kind: Kind };

const general: Row[] = [
    { key: 'enabled', label: 'AI on', kind: 'switch' },
    { key: 'reasoning_effort', label: 'Thinking level', kind: 'effort' },
    { key: 'timeout_ms', label: 'Timeout (seconds)', kind: 'seconds' },
    { key: 'max_tokens', label: 'Reply token limit', kind: 'integer' },
    { key: 'temperature', label: 'Temperature', kind: 'decimal' },
];

const tasks = [
    { id: 'meal_text', label: 'Meal from text' },
    { id: 'meal_photo', label: 'Meal from photo' },
    { id: 'service_receipt', label: 'Service receipt' },
    { id: 'weekly_insight', label: 'Weekly insight' },
    { id: 'chat', label: 'Chat' },
];

const models: Row[] = tasks.map((t) => ({
    key: `models.${t.id}`,
    label: t.label,
    kind: 'text',
}));

const limits: Row[] = tasks.map((t) => ({
    key: `limits.${t.id}`,
    label: t.id === 'weekly_insight' ? `${t.label} (per day)` : t.label,
    kind: 'integer',
}));

const groups = [
    { title: 'General', rows: general },
    { title: 'Model per task', rows: models },
    { title: 'Hourly limit per task', rows: limits },
];

const byKey = computed(
    () => new Map(props.settings.map((s) => [s.key, s] as const)),
);
</script>

<template>
    <Head :title="$t('AI settings')" />

    <h1 class="sr-only">{{ $t('AI settings') }}</h1>

    <div class="space-y-10">
        <section
            v-for="group in groups"
            :key="group.title"
            class="space-y-4"
            :aria-labelledby="`group-${group.title}`"
        >
            <Heading
                :id="`group-${group.title}`"
                variant="small"
                :title="$t(group.title)"
            />

            <template v-for="row in group.rows" :key="row.key">
                <AiSettingRow
                    v-if="byKey.get(row.key)"
                    :setting="byKey.get(row.key)!"
                    :label="row.label"
                    :kind="row.kind"
                    :efforts="efforts"
                />
            </template>
        </section>
    </div>
</template>

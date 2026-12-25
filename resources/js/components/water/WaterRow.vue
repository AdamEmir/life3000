<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Check, Minus, Plus } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { formatLitres, waterAfter } from '@/lib/water';
import { newClientKey } from '@/lib/nutrition';
import { destroy, destroyLast, store } from '@/routes/water';
import type { WaterDay } from '@/types/water';

/**
 * Water by the glass: a bar, the count in glasses and litres, "+ Glass" and, when there is a glass, "-". Taps apply
 * at once (Inertia optimistic visits) and an added glass offers Undo in a toast instead of a confirm. Each tap
 * carries its own client key, so a retried request never doubles a glass. One role="status" sentence announces the count.
 */
const props = defineProps<{ water: WaterDay }>();

const page = usePage();
const locale = computed(() => page.props.locale as string);

const litres = (ml: number) => formatLitres(ml, locale.value);
const percent = computed(() =>
    Math.min(100, (props.water.ml / props.water.goal.ml) * 100),
);
const reached = computed(() => props.water.ml >= props.water.goal.ml);

const sentence = computed(() => {
    const count = trans(':count of :goal glasses', {
        count: String(props.water.glasses),
        goal: String(props.water.goal.glasses),
    });

    return reached.value ? `${count}. ${trans('Goal reached')}` : count;
});

const couldNotSave = () =>
    trans('Could not save. Check your connection and try again.');

// Not async: false. Inertia 3 makes optimistic visits async, so quick taps queue instead of cancelling each other.
// The guard covers an Undo tapped after leaving the page, when the page has no water prop.
const options = (delta: 1 | -1) => ({
    only: ['water'],
    preserveScroll: true,
    optimistic: (p: Record<string, unknown>) => {
        const water = p.water as WaterDay | undefined;

        return water ? { water: waterAfter(water, delta) } : undefined;
    },
    onNetworkError: () => {
        toast.error(couldNotSave());
    },
    onError: (errors: Record<string, string>) => {
        toast.error(errors.date ?? couldNotSave());
    },
});

function add() {
    const clientKey = newClientKey();

    router.post(
        store(),
        { date: props.water.date, client_key: clientKey },
        {
            ...options(1),
            onSuccess: () =>
                toast(trans('Added a glass'), {
                    duration: 6000,
                    action: {
                        label: trans('Undo'),
                        onClick: () =>
                            router.delete(destroy(clientKey), options(-1)),
                    },
                }),
        },
    );
}

const removeButton = ref<InstanceType<typeof Button> | null>(null);
const addButton = ref<InstanceType<typeof Button> | null>(null);

// The "-" button disappears at 0 glasses; if it had focus, hand focus to "+ Glass" so keyboard users keep their place.
function remove() {
    const hadFocus =
        props.water.glasses === 1 &&
        removeButton.value?.$el === document.activeElement;

    router.delete(
        destroyLast({ query: { date: props.water.date } }),
        options(-1),
    );

    if (hadFocus) {
        void nextTick(() => addButton.value?.$el.focus());
    }
}
</script>

<template>
    <div class="grid gap-2" data-test="water-row">
        <div
            class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2"
        >
            <p class="min-w-0 font-medium">{{ $t('Water') }}</p>
            <div class="flex items-center gap-2">
                <Button
                    v-if="water.glasses > 0"
                    ref="removeButton"
                    type="button"
                    variant="outline"
                    class="min-h-11 min-w-11"
                    :aria-label="$t('Remove a glass')"
                    data-test="water-remove"
                    @click="remove"
                >
                    <Minus aria-hidden="true" class="size-4" />
                </Button>
                <Button
                    ref="addButton"
                    type="button"
                    class="min-h-11"
                    :aria-label="$t('Add a glass')"
                    data-test="water-add"
                    @click="add"
                >
                    <Plus aria-hidden="true" class="size-4" />{{ $t('Glass') }}
                </Button>
            </div>
        </div>

        <div
            aria-hidden="true"
            class="h-1.5 overflow-hidden rounded-full bg-muted"
        >
            <div
                class="h-full rounded-full bg-progress motion-safe:transition-[width] motion-safe:duration-500"
                :style="{ width: `${percent}%` }"
            />
        </div>

        <p
            class="min-w-0 text-sm text-muted-foreground tabular-nums"
            aria-hidden="true"
        >
            {{ water.glasses }} / {{ water.goal.glasses }} {{ $t('glasses') }} ·
            {{ litres(water.ml) }} / {{ litres(water.goal.ml) }} L
        </p>
        <p role="status" aria-atomic="true" class="sr-only">{{ sentence }}</p>

        <p v-if="reached" class="flex items-center gap-1 text-sm">
            <Check aria-hidden="true" class="size-4 shrink-0" />{{
                $t('Goal reached')
            }}
        </p>
        <p
            v-if="water.goal.source === 'default'"
            class="text-sm text-muted-foreground"
        >
            {{ $t('Log your weight to personalise this goal.') }}
        </p>
    </div>
</template>

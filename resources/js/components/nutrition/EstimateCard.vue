<script setup lang="ts">
import { router, useHttp } from '@inertiajs/vue3';
import { LoaderCircle, TriangleAlert } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';
import LlmDraftController from '@/actions/App/Modules/Llm/Http/Controllers/LlmDraftController';
import NutrientIcon from '@/components/nutrition/NutrientIcon.vue';
import { Button } from '@/components/ui/button';
import type { BackgroundEstimate } from '@/types/nutrition';

/**
 * A meal estimate still going on after its sheet closed, shown under its meal: "Analysing food…" with placeholder
 * numbers while the AI works (the meal replaces it once saved), or the failure with Try again and Dismiss.
 */
const props = defineProps<{ estimate: BackgroundEstimate }>();

const http = useHttp<Record<string, never>>();
const busy = ref(false);
const error = ref<string | null>(null);

// The page fetches the estimates again, so the card turns back to "Analysing food…" or goes away.
async function act(kind: 'retry' | 'dismiss') {
    busy.value = true;
    error.value = null;

    try {
        await http.submit(
            kind === 'retry'
                ? LlmDraftController.retry(props.estimate.id)
                : LlmDraftController.destroy(props.estimate.id),
            {
                onError: (errors) => {
                    error.value = errors.retry ?? null;
                },
            },
        );
    } catch {
        error.value = trans(
            "The AI service isn't available right now. Try again later, or enter it yourself.",
        );
    } finally {
        busy.value = false;
    }

    router.reload({ only: ['estimates', 'meals', 'day'] });
}
</script>

<template>
    <div
        v-if="estimate.status === 'pending'"
        class="space-y-2 px-3 py-3"
        role="status"
        :data-estimate="estimate.id"
        data-estimate-status="pending"
    >
        <p class="flex items-center gap-2 font-medium">
            <LoaderCircle
                class="size-4 animate-spin motion-reduce:animate-none"
                aria-hidden="true"
            />
            {{ $t('Analysing food…') }}
        </p>
        <!-- Placeholder bars where the kcal and macros will be. -->
        <div
            class="flex flex-wrap items-center gap-x-3 gap-y-1"
            aria-hidden="true"
        >
            <span class="inline-flex items-center gap-1">
                <NutrientIcon nutrient="kcal" />
                <span
                    class="h-3 w-14 rounded bg-muted motion-safe:animate-pulse"
                />
            </span>
            <span
                v-for="nutrient in ['protein', 'carbs', 'fat'] as const"
                :key="nutrient"
                class="inline-flex items-center gap-1"
            >
                <NutrientIcon :nutrient="nutrient" />
                <span
                    class="h-3 w-8 rounded bg-muted motion-safe:animate-pulse"
                />
            </span>
        </div>
        <p class="text-xs text-muted-foreground">
            {{ $t("You can carry on. It's saved here when it's ready.") }}
        </p>
    </div>
    <div
        v-else
        class="space-y-2 px-3 py-3"
        role="alert"
        :data-estimate="estimate.id"
        data-estimate-status="failed"
    >
        <p class="flex items-start gap-2 text-sm">
            <TriangleAlert
                class="mt-0.5 size-4 shrink-0 text-destructive"
                aria-hidden="true"
            />
            <span>
                <span class="font-medium">{{
                    $t("This meal wasn't saved.")
                }}</span>
                {{ estimate.message }}
            </span>
        </p>
        <p v-if="error" class="text-sm text-destructive">{{ error }}</p>
        <div class="flex justify-end gap-2">
            <Button
                type="button"
                variant="ghost"
                class="h-11"
                :disabled="busy"
                data-estimate-dismiss
                @click="act('dismiss')"
            >
                {{ $t('Dismiss') }}
            </Button>
            <Button
                type="button"
                variant="outline"
                class="h-11"
                :disabled="busy"
                data-estimate-retry
                @click="act('retry')"
            >
                {{ $t('Try again') }}
            </Button>
        </div>
    </div>
</template>

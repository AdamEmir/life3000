<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { SITES, siteLabel } from '@/lib/measurements';

/** The tape-measure tips: one general line and one per site. */
const tips: Record<(typeof SITES)[number], string> = {
    waist: 'Halfway between your lowest rib and the top of your hip bone, after a normal breath out.',
    hip: 'Around the widest part of your buttocks, feet together.',
    chest: 'Around the fullest part, under the armpits, arms relaxed.',
    arm: 'Upper arm, halfway between shoulder and elbow, arm hanging relaxed.',
    neck: "Just below the Adam's apple, tape level.",
    thigh: 'Around the widest part of one thigh, always the same side.',
};
</script>

<template>
    <Collapsible
        v-slot="{ open }"
        class="rounded-2xl border bg-card text-card-foreground"
    >
        <CollapsibleTrigger
            class="flex min-h-11 w-full items-center gap-3 rounded-2xl px-4 py-2 text-left font-medium outline-none hover:bg-accent/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
        >
            <span class="min-w-0 flex-1">{{ $t('How to measure') }}</span>
            <ChevronDown
                class="size-4 shrink-0 transition-transform"
                :class="open && 'rotate-180'"
                aria-hidden="true"
            />
        </CollapsibleTrigger>
        <CollapsibleContent class="space-y-3 px-4 pb-4 text-sm">
            <p class="text-muted-foreground">
                {{
                    $t(
                        'Measure at the same time of day, before eating, standing relaxed. Keep the tape snug but not pressing the skin, and use the same side each time.',
                    )
                }}
            </p>
            <dl class="grid gap-2">
                <div v-for="site in SITES" :key="site">
                    <dt class="font-medium">{{ $t(siteLabel(site)) }}</dt>
                    <dd class="text-muted-foreground">{{ $t(tips[site]) }}</dd>
                </div>
            </dl>
        </CollapsibleContent>
    </Collapsible>
</template>

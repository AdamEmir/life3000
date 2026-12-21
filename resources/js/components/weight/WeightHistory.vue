<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Pencil, Trash2 } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import WeightEntryController from '@/actions/App/Modules/Weight/Http/Controllers/WeightEntryController';
import WeightEntryForm from '@/components/weight/WeightEntryForm.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useConfirm } from '@/composables/useConfirm';
import { formatDate, formatKg } from '@/lib/format';
import type { Paginated, WeightEntry } from '@/types/weight';

defineProps<{
    entries: Paginated<WeightEntry>;
    today: string;
}>();

const page = usePage();
const locale = computed(() => page.props.locale as string);
const { confirm } = useConfirm();

const editing = ref<WeightEntry | null>(null);
const sheetOpen = computed({
    get: () => editing.value !== null,
    set: (open: boolean) => {
        if (!open) {
            editing.value = null;
        }
    },
});

async function remove(entry: WeightEntry) {
    const date = formatDate(entry.measured_on, locale.value);

    const ok = await confirm({
        title: trans('Delete this entry?'),
        text: trans(':weight kg on :date', {
            weight: formatKg(entry.weight_kg, locale.value),
            date,
        }),
        confirmText: trans('Delete'),
        cancelText: trans('Cancel'),
        danger: true,
    });

    if (ok) {
        router.delete(WeightEntryController.destroy.url(entry.id), {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <section aria-labelledby="weight-history-title" class="space-y-3">
        <h2 id="weight-history-title" class="text-lg font-semibold">
            {{ $t('History') }}
        </h2>

        <p
            v-if="entries.data.length === 0"
            class="rounded-xl border border-dashed p-8 text-center text-muted-foreground"
        >
            {{ $t('Start by logging your weight') }}
        </p>

        <ul v-else class="divide-y rounded-xl border">
            <li
                v-for="entry in entries.data"
                :key="entry.id"
                class="flex items-center gap-2 p-3"
            >
                <div class="min-w-0 flex-1">
                    <p class="font-medium">
                        {{ formatKg(entry.weight_kg, locale) }} kg
                        <span
                            v-if="entry.body_fat_pct"
                            class="text-sm font-normal text-muted-foreground"
                        >
                            · {{ formatKg(entry.body_fat_pct, locale) }}%
                        </span>
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{ formatDate(entry.measured_on, locale) }}
                    </p>
                    <p
                        v-if="entry.note"
                        class="truncate text-sm text-muted-foreground"
                    >
                        {{ entry.note }}
                    </p>
                </div>

                <Button
                    variant="ghost"
                    size="icon"
                    class="size-11"
                    :aria-label="
                        $t('Edit entry for :date', {
                            date: formatDate(entry.measured_on, locale),
                        })
                    "
                    @click="editing = entry"
                >
                    <Pencil />
                </Button>
                <Button
                    variant="ghost"
                    size="icon"
                    class="size-11"
                    :aria-label="
                        $t('Delete entry for :date', {
                            date: formatDate(entry.measured_on, locale),
                        })
                    "
                    @click="remove(entry)"
                >
                    <Trash2 />
                </Button>
            </li>
        </ul>

        <nav
            v-if="entries.last_page > 1"
            :aria-label="$t('Pagination')"
            class="flex items-center justify-between gap-2"
        >
            <Button
                v-if="entries.prev_page_url"
                as-child
                variant="outline"
                class="h-11"
            >
                <Link :href="entries.prev_page_url" preserve-scroll>{{
                    $t('Previous')
                }}</Link>
            </Button>
            <span v-else />

            <span class="text-sm text-muted-foreground">
                {{
                    $t('Page :current of :last', {
                        current: String(entries.current_page),
                        last: String(entries.last_page),
                    })
                }}
            </span>

            <Button
                v-if="entries.next_page_url"
                as-child
                variant="outline"
                class="h-11"
            >
                <Link :href="entries.next_page_url" preserve-scroll>{{
                    $t('Next')
                }}</Link>
            </Button>
            <span v-else />
        </nav>

        <Sheet v-model:open="sheetOpen">
            <SheetContent side="bottom" class="max-h-[90dvh] overflow-y-auto">
                <SheetHeader>
                    <SheetTitle>{{ $t('Edit entry') }}</SheetTitle>
                    <SheetDescription>
                        {{
                            $t(
                                'Change the weight, date, body fat or note of this entry.',
                            )
                        }}
                    </SheetDescription>
                </SheetHeader>
                <div v-if="editing" class="px-4 pb-4">
                    <WeightEntryForm
                        :key="editing.id"
                        :today="today"
                        :entry="editing"
                        id-prefix="edit"
                        @saved="editing = null"
                    />
                </div>
            </SheetContent>
        </Sheet>
    </section>
</template>

<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Pencil, Trash2 } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import ServiceReceiptController from '@/actions/App/Modules/Vehicles/Http/Controllers/ServiceReceiptController';
import ServiceRecordController from '@/actions/App/Modules/Vehicles/Http/Controllers/ServiceRecordController';
import { Button } from '@/components/ui/button';
import { useConfirm } from '@/composables/useConfirm';
import { formatDate, formatKm, formatMoney } from '@/lib/format';
import type { Paginated, ServiceRecord } from '@/types/vehicles';

/**
 * A car's visits, newest first: tap or the pencil edits, the bin deletes after a confirm. A visit with a receipt photo
 * links to it (a new tab).
 */
const props = defineProps<{
    vehicleId: number;
    records: Paginated<ServiceRecord>;
}>();
const emit = defineEmits<{ edit: [record: ServiceRecord] }>();

const page = usePage();
const locale = computed(() => page.props.locale as string);
const { confirm } = useConfirm();

function onRowClick(record: ServiceRecord, event: MouseEvent) {
    if (!(event.target as HTMLElement).closest('button, a')) {
        emit('edit', record);
    }
}

async function remove(record: ServiceRecord) {
    const ok = await confirm({
        title: trans('Delete this service?'),
        text: `${formatDate(record.servicedOn, locale.value)} · ${record.items.map((i) => i.name).join(', ')}`,
        confirmText: trans('Delete'),
        cancelText: trans('Cancel'),
        danger: true,
    });

    if (ok) {
        router.delete(
            ServiceRecordController.destroy.url([props.vehicleId, record.id]),
            { preserveScroll: true },
        );
    }
}
</script>

<template>
    <p
        v-if="records.data.length === 0"
        class="rounded-xl border border-dashed p-6 text-center text-muted-foreground"
    >
        {{ $t('No services logged yet.') }}
    </p>
    <ul v-else class="divide-y rounded-2xl border bg-card">
        <li
            v-for="record in records.data"
            :key="record.id"
            :data-record-id="record.id"
            class="flex cursor-pointer items-center gap-2 bg-card p-3 first:rounded-t-2xl last:rounded-b-2xl hover:bg-accent/50"
            @click="onRowClick(record, $event)"
        >
            <div class="min-w-0 flex-1">
                <p class="font-medium">
                    {{ formatDate(record.servicedOn, locale) }}
                    <span class="text-sm font-normal text-muted-foreground">
                        · {{ formatKm(record.odometerKm, locale) }}
                    </span>
                </p>
                <p class="text-sm">
                    {{ record.items.map((i) => i.name).join(', ') }}
                </p>
                <p class="text-sm text-muted-foreground">
                    <span v-if="record.workshop">{{ record.workshop }}</span>
                    <span v-if="record.workshop && record.totalCost !== null">
                        ·
                    </span>
                    <span v-if="record.totalCost !== null">{{
                        formatMoney(record.totalCost, locale)
                    }}</span>
                </p>
            </div>
            <a
                v-if="record.hasReceipt"
                :href="
                    ServiceReceiptController.show.url([vehicleId, record.id])
                "
                target="_blank"
                rel="noopener"
                class="inline-flex min-h-11 items-center rounded-lg px-2 text-sm font-medium text-link underline-offset-4 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                data-receipt-link
            >
                {{ $t('View receipt') }}
                <span class="sr-only">{{ $t('(opens in a new tab)') }}</span>
                <span class="sr-only">
                    {{ formatDate(record.servicedOn, locale) }}</span
                >
            </a>
            <Button
                variant="ghost"
                size="icon"
                class="size-11"
                :aria-label="
                    $t('Edit service on :date', {
                        date: formatDate(record.servicedOn, locale),
                    })
                "
                @click="emit('edit', record)"
            >
                <Pencil />
            </Button>
            <Button
                variant="ghost"
                size="icon"
                class="size-11"
                :aria-label="
                    $t('Delete service on :date', {
                        date: formatDate(record.servicedOn, locale),
                    })
                "
                @click="remove(record)"
            >
                <Trash2 />
            </Button>
        </li>
    </ul>

    <nav
        v-if="records.last_page > 1"
        :aria-label="$t('Pagination')"
        class="mt-3 flex items-center justify-between gap-2"
    >
        <Button
            v-if="records.prev_page_url"
            as-child
            variant="outline"
            class="h-11"
        >
            <Link :href="records.prev_page_url" preserve-scroll>{{
                $t('Previous')
            }}</Link>
        </Button>
        <span v-else />
        <span class="text-sm text-muted-foreground">
            {{
                $t('Page :current of :last', {
                    current: String(records.current_page),
                    last: String(records.last_page),
                })
            }}
        </span>
        <Button
            v-if="records.next_page_url"
            as-child
            variant="outline"
            class="h-11"
        >
            <Link :href="records.next_page_url" preserve-scroll>{{
                $t('Next')
            }}</Link>
        </Button>
        <span v-else />
    </nav>
</template>

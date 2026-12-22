<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ServiceStatusBadge from '@/components/vehicles/ServiceStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { dueText, intervalText } from '@/lib/vehicles';
import type { UpcomingService } from '@/types/vehicles';

/** The car's tracked services, most urgent first; services without history offer "Log last service". */
defineProps<{ services: UpcomingService[] }>();
const emit = defineEmits<{ logService: [serviceTypeId: number] }>();

const page = usePage();
const locale = computed(() => page.props.locale as string);
</script>

<template>
    <p
        v-if="services.length === 0"
        class="rounded-xl border border-dashed p-6 text-center text-muted-foreground"
    >
        {{ $t('This car tracks no services yet.') }}
    </p>
    <ul v-else class="divide-y rounded-2xl border bg-card">
        <li
            v-for="service in services"
            :key="service.serviceTypeId"
            class="flex flex-wrap items-center gap-x-3 gap-y-1 p-3"
            :data-service-type="service.serviceTypeId"
        >
            <div class="min-w-0 flex-1">
                <p class="font-medium">{{ service.name }}</p>
                <p class="text-sm text-muted-foreground">
                    {{
                        service.status === 'unknown'
                            ? intervalText(service, locale)
                            : dueText(service, locale)
                    }}
                </p>
            </div>
            <ServiceStatusBadge :status="service.status" />
            <Button
                v-if="service.status === 'unknown'"
                variant="outline"
                class="h-11 w-full sm:w-auto"
                @click="emit('logService', service.serviceTypeId)"
            >
                {{ $t('Log last service') }}
            </Button>
        </li>
    </ul>
</template>

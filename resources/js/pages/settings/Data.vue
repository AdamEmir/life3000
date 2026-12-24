<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { edit, exportMethod } from '@/routes/account/data';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Your data',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head :title="$t('Your data')" />

    <h1 class="sr-only">{{ $t('Your data') }}</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            :title="$t('Your data')"
            :description="
                $t(
                    'Download everything you\'ve logged as spreadsheets (CSV) in one ZIP file. Photos and AI insights aren\'t included.',
                )
            "
        />

        <!-- A plain link, not an Inertia link, so the browser downloads the file. -->
        <Button as-child class="h-11">
            <a :href="exportMethod().url" download>
                <Download class="h-4 w-4" aria-hidden="true" />
                {{ $t('Download my data') }}
            </a>
        </Button>

        <p class="text-sm text-muted-foreground">
            {{ $t('You may be asked to confirm your password first.') }}
        </p>
    </div>
</template>

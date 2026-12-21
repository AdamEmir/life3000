import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import type { FlashToast } from '@/types/ui';

const SUCCESS_DURATION_MS = 2000;

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (!data) {
            return;
        }

        // A success is also confirmed in place (pulse + check icon), so its toast is short.
        toast[data.type](
            data.message,
            data.type === 'success' ? { duration: SUCCESS_DURATION_MS } : {},
        );
    });
}

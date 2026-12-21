import Swal from 'sweetalert2';

export type ConfirmOptions = {
    title: string;
    text?: string;
    confirmText: string;
    cancelText: string;
    danger?: boolean;
};

// Same classes as the shadcn Button (default / destructive / outline variants, incl. its 44 px minimum on phones and
// touch screens).
const buttonBase =
    'inline-flex h-9 min-w-11 max-md:min-h-11 pointer-coarse:min-h-11 items-center justify-center gap-2 whitespace-nowrap rounded-md px-4 py-2 text-sm font-medium transition-all outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';
const confirmDefault = `${buttonBase} bg-primary text-primary-foreground hover:bg-primary/90`;
const confirmDanger = `${buttonBase} bg-destructive text-white hover:bg-destructive/90 focus-visible:ring-destructive/20 dark:bg-destructive/60 dark:focus-visible:ring-destructive/40`;
const cancel = `${buttonBase} border bg-background shadow-xs hover:bg-accent hover:text-accent-foreground dark:border-input dark:bg-input/30 dark:hover:bg-input/50`;

/**
 * Confirmation dialog on SweetAlert2. Callers pass already translated
 * strings; this composable translates nothing itself.
 */
export function useConfirm() {
    async function confirm(options: ConfirmOptions): Promise<boolean> {
        const result = await Swal.fire({
            title: options.title,
            text: options.text,
            showCancelButton: true,
            confirmButtonText: options.confirmText,
            cancelButtonText: options.cancelText,
            reverseButtons: true,
            focusCancel: options.danger === true,
            returnFocus: true,
            buttonsStyling: false,
            customClass: {
                popup: 'life-swal',
                title: 'life-swal-title',
                htmlContainer: 'life-swal-text',
                actions: 'life-swal-actions',
                confirmButton: options.danger ? confirmDanger : confirmDefault,
                cancelButton: cancel,
            },
        });

        return result.isConfirmed;
    }

    return { confirm };
}

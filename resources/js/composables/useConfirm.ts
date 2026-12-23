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
    'inline-flex h-9 min-w-11 max-md:min-h-11 pointer-coarse:min-h-11 items-center justify-center gap-2 whitespace-nowrap rounded-lg px-4 py-2 text-sm font-medium transition-all outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background';
const confirmDefault = `${buttonBase} bg-primary text-primary-foreground hover:bg-primary-hover`;
const confirmDanger = `${buttonBase} bg-destructive text-white hover:bg-destructive/90 focus-visible:ring-destructive/20 dark:bg-destructive/60 dark:focus-visible:ring-destructive/40`;
const cancel = `${buttonBase} border bg-card shadow-xs hover:bg-accent hover:text-accent-foreground dark:border-input dark:bg-input/30 dark:hover:bg-input/50`;

/**
 * The innermost open reka dialog (a bottom sheet), if any. A modal dialog sets
 * `pointer-events: none` on the body and traps focus inside itself, so a
 * confirm mounted on the body could be neither clicked nor focused.
 */
function openDialog(): HTMLElement | undefined {
    const dialogs = document.querySelectorAll<HTMLElement>(
        '[role="dialog"][data-state="open"]',
    );

    return dialogs[dialogs.length - 1];
}

/**
 * Confirmation dialog on SweetAlert2. Opened from inside a sheet, it mounts in
 * that sheet so it stays clickable and keyboard reachable. Callers pass already translated
 * strings; this composable translates nothing itself.
 */
export function useConfirm() {
    async function confirm(options: ConfirmOptions): Promise<boolean> {
        const result = await Swal.fire({
            target: openDialog() ?? 'body',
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

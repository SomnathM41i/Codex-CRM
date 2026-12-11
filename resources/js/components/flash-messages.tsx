import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast, Toaster } from 'sonner';
import { useAppearance } from '@/hooks/use-appearance';

/** Shows the server's one-time flash messages (session 'success' / 'warning' / 'error') as toasts. */
export function FlashMessages() {
    const { flash } = usePage().props;
    const { appearance } = useAppearance();

    useEffect(() => {
        if (flash?.success) {
            toast.success(flash.success);
        }

        if (flash?.error) {
            toast.error(flash.error);
        }

        if (flash?.warning) {
            toast.warning(flash.warning, { duration: 10000 });
        }
    }, [flash?.success, flash?.error, flash?.warning]);

    return <Toaster theme={appearance} richColors closeButton />;
}

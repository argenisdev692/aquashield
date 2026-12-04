/**
 * Turns the redirect-flashed status or error into a toast. Mounted by
 * `AppLayout`; the region itself (`Toaster`) lives at the app root, so a toast
 * outlives the page that raised it. A confirmation leaves after five seconds
 * (hover or focus holds it); an error stays until it is closed.
 */
import { useEffect } from 'react';
import { usePage } from '@inertiajs/react';
import { toasts } from '@/Components/Toaster';
import { statusMessage } from '@/lib/auth';

interface Flash {
    status?: string | null;
    error?: string | null;
}

/* A flash object is shown once, however often the layout mounts around it. */
const shown = new WeakSet<Flash>();

export default function FlashToasts() {
    const { flash } = usePage<{ [key: string]: unknown; flash?: Flash }>().props;

    useEffect(() => {
        if (flash === undefined || shown.has(flash)) {
            return;
        }

        shown.add(flash);

        // Fortify flashes slug keys (`profile-information-updated`).
        const status = statusMessage(flash.status ?? null);

        if (status !== null) {
            toasts.add({ title: status, type: 'success' });
        }

        if (flash.error) {
            // A failure must not vanish before it is read.
            toasts.add({ title: flash.error, type: 'error', timeout: 0, priority: 'high' });
        }
    }, [flash]);

    return null;
}

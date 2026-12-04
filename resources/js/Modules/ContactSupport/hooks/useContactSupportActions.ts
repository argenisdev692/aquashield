/**
 * The inbox writes, shared by the list and the detail screen. Each one is an
 * Inertia visit that stays on the page and then refreshes the unread badge.
 */
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { useRefreshUnreadContacts } from './useUnreadContacts';

export interface ContactSupportTarget {
    uuid: string;
    full_name: string;
}

export function useContactSupportActions() {
    const refreshUnread = useRefreshUnreadContacts();

    /* One write at a time; the content stays on screen while it runs. */
    const [busy, setBusy] = useState(false);
    const [actionError, setActionError] = useState<string | null>(null);
    const [pendingDelete, setPendingDelete] = useState<ContactSupportTarget | null>(null);
    const [deletePending, setDeletePending] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);

    const write = (
        method: 'post' | 'patch',
        url: string,
        data: { uuids: string[] } | { read: boolean } | Record<string, never> = {},
    ): void => {
        if (busy) {
            return;
        }

        setBusy(true);
        setActionError(null);
        router[method](url, data, {
            preserveScroll: true,
            ...writeFailureHandlers(
                setActionError,
                'The action could not be completed. Try again.',
            ),
            onSuccess: refreshUnread,
            onFinish: () => setBusy(false),
        });
    };

    const askDelete = (target: ContactSupportTarget): void => {
        setActionError(null);
        setDeleteError(null);
        setPendingDelete(target);
    };

    const cancelDelete = (): void => setPendingDelete(null);

    /* A refusal stays inside the open dialog, where the user is looking. */
    const confirmDelete = (): void => {
        if (pendingDelete === null || deletePending) {
            return;
        }

        setDeletePending(true);
        setDeleteError(null);
        router.delete(`/contact-supports/${pendingDelete.uuid}`, {
            preserveScroll: true,
            ...writeFailureHandlers(setDeleteError, 'The message could not be deleted. Try again.'),
            onSuccess: () => {
                setPendingDelete(null);
                refreshUnread();
            },
            onFinish: () => setDeletePending(false),
        });
    };

    return {
        busy,
        actionError,
        pendingDelete,
        deletePending,
        deleteError,
        markRead: (uuid: string, read: boolean) =>
            write('patch', `/contact-supports/${uuid}/read`, { read }),
        restore: (uuid: string) => write('patch', `/contact-supports/${uuid}/restore`),
        bulkDelete: (uuids: string[]) => write('post', '/contact-supports/bulk-delete', { uuids }),
        bulkRestore: (uuids: string[]) =>
            write('post', '/contact-supports/bulk-restore', { uuids }),
        askDelete,
        cancelDelete,
        confirmDelete,
    };
}

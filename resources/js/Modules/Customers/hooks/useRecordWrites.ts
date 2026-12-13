/**
 * The writes a customer or property screen can make to one record or a page of
 * them: soft delete, restore and the two bulk actions.
 *
 * Four screens (two lists, two files) do exactly this, so the in-flight flags,
 * the refusal copy and the double-click guard live once. Each is an Inertia
 * visit, not a mutation: the server redirects back and the page's props are the
 * new truth. A refusal (a customer who is the last owner of a property, an
 * e-mail someone else now holds) arrives as a 422 and is reported in place.
 */
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { INTERRUPTED_COPY, interruptibleWriteHandlers } from '@/lib/inertia-errors';

type UrlFor = (uuid?: string, tail?: string) => string;

export function useRecordWrites(urlFor: UrlFor, singular: string) {
    const [writePending, setWritePending] = useState(false);
    const [writeError, setWriteError] = useState<string | null>(null);
    const [deletePending, setDeletePending] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const { url } = usePage();
    const [seenUrl, setSeenUrl] = useState(url);

    // A refusal belongs to the view it was made in. "Interrupted" stays: the
    // visit that interrupted the write is usually what changed the view.
    if (seenUrl !== url) {
        setSeenUrl(url);
        setWriteError((current) => (current === INTERRUPTED_COPY ? current : null));
    }

    // A second write would cancel the one still in flight, so it is not started.
    // That holds across kinds: a delete and a restore/bulk write exclude each other.
    const startWrite = (): boolean => {
        if (writePending || deletePending) {
            return false;
        }

        setWriteError(null);
        setWritePending(true);

        return true;
    };

    const writeOptions = (onSuccess?: () => void) => ({
        preserveScroll: true,
        ...interruptibleWriteHandlers(setWriteError),
        onSuccess,
        onFinish: () => setWritePending(false),
    });

    const bulk = (
        action: 'bulk-delete' | 'bulk-restore',
        uuids: string[],
        onSuccess?: () => void,
    ): void => {
        if (startWrite()) {
            router.post(urlFor(undefined, `/${action}`), { uuids }, writeOptions(onSuccess));
        }
    };

    const restore = (uuid: string, onSuccess?: () => void): void => {
        if (startWrite()) {
            router.patch(urlFor(uuid, '/restore'), {}, writeOptions(onSuccess));
        }
    };

    const remove = (uuid: string, onSuccess?: () => void): void => {
        if (deletePending || writePending) {
            return;
        }

        setDeletePending(true);
        setDeleteError(null);
        router.delete(urlFor(uuid), {
            preserveScroll: true,
            ...interruptibleWriteHandlers(
                setDeleteError,
                `The ${singular} could not be deleted. Try again.`,
            ),
            onSuccess,
            onFinish: () => setDeletePending(false),
        });
    };

    const clearErrors = (): void => {
        setWriteError(null);
        setDeleteError(null);
    };

    return {
        writePending,
        writeError,
        deletePending,
        deleteError,
        bulk,
        restore,
        remove,
        clearErrors,
    };
}

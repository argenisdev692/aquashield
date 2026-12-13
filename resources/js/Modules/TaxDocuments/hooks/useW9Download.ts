/**
 * TaxDocuments network boundary (architecture invariant 1) for the one read the
 * screens do not get as page props: the PDF of a form.
 *
 * A plain link would turn every refusal (a throttle, an expired session, the
 * approved form missing from storage) into a top-level error page. Fetching the
 * bytes keeps the history on screen and puts the reason above the versions. The
 * file prints the full taxpayer number, so it is saved and never kept: the
 * server answers `no-store`, and nothing here caches it.
 */
import { useEffect, useRef, useState } from 'react';
import { saveDownloadedFile } from '@/lib/download';
import { downloadFile, HttpRequestError } from '@/lib/http';
import { formUrl, type W9Form } from '../definitions';

export interface W9Download {
    download: (form: W9Form) => Promise<void>;
    /** The version being prepared, so only its button shows the wait. */
    pendingUuid: string | null;
    /** Product copy; a refusal with no case of its own keeps the app's 4xx wording. */
    error: string | null;
}

const messageFor = (cause: unknown): string => {
    if (cause instanceof HttpRequestError) {
        switch (cause.status) {
            case 401:
            case 419:
                return 'Your session expired. Reload the page and sign in again.';
            case 403:
                return 'You do not have permission to take this form.';
            case 404:
                return 'This form no longer exists. Refresh the page.';
            case 429:
                return 'Too many downloads. Wait a minute and try again.';
            default:
                return cause.message;
        }
    }

    if (cause instanceof DOMException && cause.name === 'TimeoutError') {
        return 'The PDF took too long to prepare. Try again.';
    }

    return 'The request could not reach the server. Check your connection and try again.';
};

export function useW9Download(): W9Download {
    const [pendingUuid, setPendingUuid] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const current = useRef<AbortController | null>(null);

    // Leaving the page cancels a render that is still running.
    useEffect(() => () => current.current?.abort(), []);

    const download = async (form: W9Form): Promise<void> => {
        if (current.current !== null) {
            return;
        }

        const controller = new AbortController();
        current.current = controller;
        setPendingUuid(form.uuid);
        setError(null);

        try {
            const file = await downloadFile(formUrl(form.uuid, '/pdf'), controller.signal);

            saveDownloadedFile(file.blob, file.filename, `w-9-v${form.version}.pdf`);
        } catch (cause) {
            if (!controller.signal.aborted) {
                setError(messageFor(cause));
            }
        } finally {
            current.current = null;
            setPendingUuid(null);
        }
    };

    return { download, pendingUuid, error };
}

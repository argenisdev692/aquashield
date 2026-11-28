import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { xsrfToken } from '@/lib/http';

/**
 * Profile photo transport for the account screen.
 *
 * The page selects a File; this hook owns the multipart request and the
 * follow-up Inertia reload that refreshes both the page prop and the shell
 * avatar. The server re-encodes to WebP and stores through StoragePort (R2).
 */
export class ProfilePhotoUploadError extends Error {
    constructor(message: string) {
        super(message);
        this.name = 'ProfilePhotoUploadError';
    }
}

const UPLOAD_TIMEOUT_MS = 60_000;

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null;

const isTimeout = (value: unknown): boolean =>
    value instanceof DOMException && value.name === 'TimeoutError';

function messageFrom(payload: unknown, status: number): string {
    // A 5xx body may carry an exception message; never surface it (same rule
    // as lib/http.ts). Field errors and 4xx copy are app-authored.
    if (status < 500 && isRecord(payload)) {
        const errors = payload.errors;

        if (
            isRecord(errors) &&
            Array.isArray(errors.photo) &&
            typeof errors.photo[0] === 'string'
        ) {
            return errors.photo[0];
        }

        if (typeof payload.message === 'string' && payload.message !== '') {
            return payload.message;
        }
    }

    return status === 419
        ? 'Your session expired. Reload the page and try again.'
        : 'The profile photo could not be saved. Try again.';
}

async function send(
    method: 'POST' | 'DELETE',
    signal: AbortSignal,
    body?: FormData,
): Promise<void> {
    const response = await fetch('/settings/profile/photo', {
        method,
        body,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        // An 8 MP phone photo can be slow, but it must not hang forever.
        signal: AbortSignal.any([signal, AbortSignal.timeout(UPLOAD_TIMEOUT_MS)]),
    });

    if (!response.ok) {
        const payload: unknown = await response.json().catch(() => null);
        throw new ProfilePhotoUploadError(messageFrom(payload, response.status));
    }
}

export function useProfilePhotoUpload() {
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const request = useRef<AbortController | null>(null);

    useEffect(
        () => () => {
            request.current?.abort();
            request.current = null;
        },
        [],
    );

    const begin = (): AbortController => {
        request.current?.abort();

        const controller = new AbortController();
        request.current = controller;

        return controller;
    };

    const upload = async (file: File): Promise<void> => {
        const controller = begin();
        setUploading(true);
        setError(null);

        try {
            const body = new FormData();
            body.append('photo', file);

            await send('POST', controller.signal, body);

            if (controller.signal.aborted) {
                return;
            }

            router.reload({ only: ['user'] });
        } catch (exception) {
            if (controller.signal.aborted) {
                return;
            }

            setError(
                isTimeout(exception)
                    ? 'The upload timed out. Try again.'
                    : exception instanceof Error
                      ? exception.message
                      : 'The profile photo could not be saved. Try again.',
            );
        } finally {
            if (request.current === controller) {
                request.current = null;
                setUploading(false);
            }
        }
    };

    const remove = async (): Promise<void> => {
        const controller = begin();
        setUploading(true);
        setError(null);

        try {
            await send('DELETE', controller.signal);

            if (controller.signal.aborted) {
                return;
            }

            router.reload({ only: ['user'] });
        } catch (exception) {
            if (controller.signal.aborted) {
                return;
            }

            setError(
                isTimeout(exception)
                    ? 'The request timed out. Try again.'
                    : exception instanceof Error
                      ? exception.message
                      : 'The profile photo could not be removed. Try again.',
            );
        } finally {
            if (request.current === controller) {
                request.current = null;
                setUploading(false);
            }
        }
    };

    return { uploading, error, upload, remove };
}

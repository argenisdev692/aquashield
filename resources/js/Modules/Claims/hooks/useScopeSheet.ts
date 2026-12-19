/**
 * The writes of the scope sheet screen and its PDF: the only network boundary
 * of that screen.
 *
 * Every change is saved as it is made. One write runs at a time, because Inertia
 * cancels a visit still in flight when another starts; a failure is reported
 * beside the section that asked for it.
 */
import { router, usePoll } from '@inertiajs/react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { shrinkPhoto } from '@/lib/image';
import { HttpRequestError, requestJson } from '@/lib/http';
import { httpErrorCopy, interruptibleWriteHandlers } from '@/lib/inertia-errors';
import { scopeSheetUrl } from '../definitions';

type WriteOptions = Parameters<typeof router.put>[2];

export interface ScopeSheetWrites {
    /** The section being written, or null. */
    busy: string | null;
    failure: { section: string; message: string } | null;
    /** Starts a write unless one is running; `false` when it was not started. */
    run: (
        section: string,
        send: (options: WriteOptions) => void,
        onSuccess?: () => void,
        onFinish?: () => void,
    ) => boolean;
    /** Shrinks the files, then uploads them to `url`. */
    upload: (section: string, url: string, files: readonly File[]) => void;
}

export function useScopeSheetWrites(): ScopeSheetWrites {
    const [busy, setBusy] = useState<string | null>(null);
    const [failure, setFailure] = useState<ScopeSheetWrites['failure']>(null);
    // Read by event handlers only: two events in one tick must not both start.
    const running = useRef(false);

    const release = (): void => {
        running.current = false;
        setBusy(null);
    };

    const options = (
        section: string,
        onSuccess?: () => void,
        onFinish?: () => void,
    ): WriteOptions => ({
        preserveScroll: true,
        preserveState: true,
        ...interruptibleWriteHandlers((message) => setFailure({ section, message })),
        onSuccess: () => onSuccess?.(),
        onFinish: () => {
            release();
            onFinish?.();
        },
    });

    const claim = (section: string): boolean => {
        if (running.current) {
            return false;
        }

        running.current = true;
        setBusy(section);
        setFailure(null);

        return true;
    };

    return {
        busy,
        failure,
        run: (section, send, onSuccess, onFinish) => {
            if (!claim(section)) {
                return false;
            }

            send(options(section, onSuccess, onFinish));

            return true;
        },
        upload: (section, url, files) => {
            if (files.length === 0 || !claim(section)) {
                return;
            }

            void Promise.all(files.map(shrinkPhoto))
                .then((photos) => {
                    router.post(url, { photos }, { ...options(section), forceFormData: true });
                })
                .catch(() => {
                    release();
                    setFailure({ section, message: 'The photos could not be read. Try again.' });
                });
        },
    };
}

const POLL_MS = 5_000;
/** A sheet with many photos prints in well under this. */
const WAIT_LIMIT_MS = 180_000;

const downloadFailure = (reason: unknown): string => {
    if (!(reason instanceof HttpRequestError)) {
        return 'The PDF could not be downloaded. Try again.';
    }

    if (reason.status === 404) {
        return 'That PDF is not available. Reload the page.';
    }

    return reason.status > 0 ? httpErrorCopy(reason.status) : reason.message;
};

/** Registering the sheet, watching for its PDF and downloading it. */
export function useScopeSheetPdf(claimUuid: string, current: boolean) {
    const [pending, setPending] = useState(false);
    const [failure, setFailure] = useState<string | null>(null);
    const [requested, setRequested] = useState(false);
    const [expired, setExpired] = useState(false);
    const downloading = useRef<AbortController | null>(null);
    const waiting = requested && !current && !expired;

    // A failed round is silent: the next one asks again, and the time limit speaks.
    const poll = usePoll(
        POLL_MS,
        {
            only: ['sheet'],
            showProgress: false,
            onHttpException: () => false,
            onNetworkError: () => false,
        },
        { autoStart: false },
    );
    const startPoll = useEffectEvent(() => poll.start());
    const stopPoll = useEffectEvent(() => poll.stop());

    useEffect(() => {
        if (!waiting) {
            return;
        }

        startPoll();
        const limit = window.setTimeout(() => setExpired(true), WAIT_LIMIT_MS);

        return () => {
            window.clearTimeout(limit);
            stopPoll();
        };
    }, [waiting]);

    useEffect(() => () => downloading.current?.abort(), []);

    const register = (): void => {
        setFailure(null);
        setPending(true);
        router.post(
            scopeSheetUrl(claimUuid, '/document'),
            {},
            {
                preserveScroll: true,
                preserveState: true,
                ...interruptibleWriteHandlers(setFailure),
                onSuccess: () => {
                    setRequested(true);
                    setExpired(false);
                },
                onFinish: () => setPending(false),
            },
        );
    };

    const download = (): void => {
        downloading.current?.abort();
        const controller = new AbortController();
        const { signal } = controller;
        downloading.current = controller;
        setFailure(null);
        setPending(true);

        void requestJson(scopeSheetUrl(claimUuid, '/document'), { signal })
            .then((payload) => {
                if (
                    typeof payload !== 'object' ||
                    payload === null ||
                    !('url' in payload) ||
                    typeof payload.url !== 'string'
                ) {
                    throw new Error('Unexpected document link.');
                }

                // The link is served as an attachment, so the page stays where it is.
                if (!signal.aborted) {
                    window.location.assign(payload.url);
                }
            })
            .catch((reason: unknown) => {
                if (!signal.aborted) {
                    setFailure(downloadFailure(reason));
                }
            })
            .finally(() => {
                if (!signal.aborted) {
                    setPending(false);
                }
            });
    };

    const progress = (): string => {
        if (!requested) {
            return '';
        }

        if (current) {
            return 'The PDF is ready.';
        }

        return expired
            ? 'The PDF is still not ready. Reload the page in a few minutes.'
            : 'Preparing the PDF. This page updates by itself.';
    };

    return { pending, failure, waiting, progress: progress(), register, download };
}

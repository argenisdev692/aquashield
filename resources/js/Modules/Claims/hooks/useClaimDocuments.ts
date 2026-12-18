/**
 * The claim file's documents: download a short-lived link, ask for a missing
 * agreement or assign the public adjuster, and watch for the PDF the queue then
 * writes.
 */
import { router, usePoll } from '@inertiajs/react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { HttpRequestError } from '@/lib/http';
import { httpErrorCopy, interruptibleWriteHandlers } from '@/lib/inertia-errors';
import { claimUrl } from '../definitions';
import { claimDocumentUrl } from './claimRequests';

export type ClaimDocument = 'agreement' | 'public-adjuster';

const POLL_MS = 5_000;
/** The queue answers in seconds. Past this, asking on in silence helps nobody. */
const WAIT_LIMIT_MS = 120_000;

const downloadFailure = (reason: unknown): string => {
    if (!(reason instanceof HttpRequestError)) {
        return 'The document could not be downloaded. Try again.';
    }

    if (reason.status === 404) {
        return 'That document is not available. Reload the page.';
    }

    // Without a status, the message already says what happened.
    return reason.status > 0 ? httpErrorCopy(reason.status) : reason.message;
};

export function useClaimDocuments(uuid: string, ready: Readonly<Record<ClaimDocument, boolean>>) {
    const [pending, setPending] = useState(false);
    const [failure, setFailure] = useState<string | null>(null);
    const [requested, setRequested] = useState<ClaimDocument | null>(null);
    const [expired, setExpired] = useState(false);
    const downloading = useRef<AbortController | null>(null);
    const waiting = requested !== null && !ready[requested] && !expired;

    // A failed round is silent: the next one asks again, and the time limit speaks.
    const poll = usePoll(
        POLL_MS,
        {
            only: ['claim'],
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
    }, [waiting, requested]);

    useEffect(() => () => downloading.current?.abort(), []);

    const options = (document: ClaimDocument) => {
        setFailure(null);
        setPending(true);

        return {
            preserveScroll: true,
            ...interruptibleWriteHandlers(setFailure),
            onSuccess: () => {
                setRequested(document);
                setExpired(false);
            },
            onFinish: () => setPending(false),
        };
    };

    const download = (document: ClaimDocument): void => {
        downloading.current?.abort();
        const controller = new AbortController();
        const { signal } = controller;
        downloading.current = controller;
        setFailure(null);
        setPending(true);

        void claimDocumentUrl(uuid, document, signal)
            .then((url) => {
                // The link is served as an attachment, so the page stays where it is.
                if (!signal.aborted) {
                    window.location.assign(url);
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
        if (requested === null) {
            return '';
        }

        if (ready[requested]) {
            return 'Your document is ready.';
        }

        return expired
            ? 'The document is still not ready. Reload the page in a few minutes.'
            : 'Preparing your document. This page updates by itself.';
    };

    return {
        pending,
        failure,
        /** The document being prepared, or null. */
        waitingFor: waiting ? requested : null,
        progress: progress(),
        download,
        requestAgreement: (): void =>
            router.post(claimUrl(uuid, '/agreement'), {}, options('agreement')),
        assignAdjuster: (adjuster: string): void =>
            router.put(
                claimUrl(uuid, '/public-adjuster'),
                { public_adjuster_uuid: adjuster },
                options('public-adjuster'),
            ),
    };
}

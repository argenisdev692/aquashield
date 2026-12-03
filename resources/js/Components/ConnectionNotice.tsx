/**
 * App-wide notice for the failures a page cannot explain on its own: the
 * browser went offline, an Inertia visit never reached the server, or a lazy
 * chunk disappeared after a deployment.
 *
 * Only a read is offered a retry. A write that lost its response may already
 * have been applied, so the user is told to check before repeating it.
 */
import { useEffect, useState, useSyncExternalStore } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { reportClientError } from '@/lib/client-log';

type Failure = { kind: 'read'; url: string } | { kind: 'write' } | { kind: 'asset' };

interface TrackedVisit {
    method: string;
    url: string;
}

const subscribeOnline = (listener: () => void): (() => void) => {
    window.addEventListener('online', listener);
    window.addEventListener('offline', listener);

    return () => {
        window.removeEventListener('online', listener);
        window.removeEventListener('offline', listener);
    };
};

const COPY: Record<Failure['kind'] | 'offline', string> = {
    offline: 'You are offline. Changes cannot be saved until the connection returns.',
    read: 'The page could not be loaded. Check your connection and try again.',
    write: 'The connection failed. Check whether your change was saved before trying again.',
    asset: 'Part of the app could not be loaded. Reload the page to continue.',
};

export default function ConnectionNotice() {
    const online = useSyncExternalStore(
        subscribeOnline,
        () => navigator.onLine,
        () => true,
    );
    const [failure, setFailure] = useState<Failure | null>(null);

    useEffect(() => {
        let inFlight: TrackedVisit[] = [];

        const offStart = router.on('start', (event) => {
            const { method, url } = event.detail.visit;
            inFlight.push({ method, url: url.href });
            setFailure((current) => (current?.kind === 'asset' ? current : null));
        });

        const offFinish = router.on('finish', (event) => {
            const { href } = event.detail.visit.url;

            // Deferred a tick so `networkError` can still see the failed visit.
            window.setTimeout(() => {
                const index = inFlight.findIndex((visit) => visit.url === href);
                inFlight = inFlight.filter((_, position) => position !== index);
            }, 0);
        });

        const offNetworkError = router.on('networkError', (event) => {
            event.preventDefault();

            const hasWrite = inFlight.some((visit) => visit.method !== 'get');
            const read = inFlight.at(-1);

            setFailure(
                hasWrite || read === undefined
                    ? { kind: 'write' }
                    : { kind: 'read', url: read.url },
            );
            reportClientError({ kind: 'network', message: event.detail.error.message });
        });

        const offHttpException = router.on('httpException', (event) => {
            const { status, headers } = event.detail.response;

            // Inertia still shows its own response modal; this only records it.
            if (status >= 500) {
                reportClientError({
                    kind: 'http',
                    message: `Inertia visit failed with HTTP ${status}`,
                    status,
                    requestId: headers['x-request-id'] ?? null,
                });
            }
        });

        const onPreloadError = (): void => {
            setFailure({ kind: 'asset' });
            reportClientError({ kind: 'asset', message: 'A lazy chunk could not be loaded' });
        };

        window.addEventListener('vite:preloadError', onPreloadError);

        return () => {
            offStart();
            offFinish();
            offNetworkError();
            offHttpException();
            window.removeEventListener('vite:preloadError', onPreloadError);
        };
    }, []);

    const message = !online ? COPY.offline : failure === null ? null : COPY[failure.kind];

    return (
        <div
            role="alert"
            className="pointer-events-none fixed inset-x-0 top-3 z-60 flex justify-center px-3"
        >
            {message !== null && (
                <div className="pointer-events-auto flex max-w-xl flex-wrap items-center gap-3 rounded-lg border border-aq-warning/50 bg-surface-0 px-4 py-3 text-sm text-surface-900 shadow-lg dark:bg-surface-900 dark:text-surface-0">
                    <p>{message}</p>
                    {online && failure?.kind === 'read' && (
                        <Button
                            type="button"
                            size="sm"
                            onClick={() => router.visit(failure.url, { preserveScroll: true })}
                        >
                            Retry
                        </Button>
                    )}
                    {online && failure?.kind === 'asset' && (
                        <Button type="button" size="sm" onClick={() => window.location.reload()}>
                            Reload
                        </Button>
                    )}
                    {online && failure !== null && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => setFailure(null)}
                        >
                            Dismiss
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}

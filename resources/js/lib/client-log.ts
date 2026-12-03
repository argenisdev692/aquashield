/**
 * Browser failures that would otherwise die in the user's console, sent to
 * `POST /client-errors` so they land in the Laravel log.
 *
 * Only a kind, a trimmed message, the path (never the query string) and the
 * failed request's id leave the browser. Reporting is best effort: it never
 * throws, never reports itself and is capped per page load so an error loop
 * cannot flood the log.
 */
import { postKeepalive, REQUEST_FAILED_EVENT } from '@/lib/http';

export type ClientErrorKind = 'render' | 'script' | 'promise' | 'network' | 'http' | 'asset';

export interface ClientErrorReport {
    kind: ClientErrorKind;
    message: string;
    status?: number;
    requestId?: string | null;
}

const ENDPOINT = '/client-errors';
const MAX_REPORTS = 10;
const MAX_MESSAGE = 500;

const seen = new Set<string>();
let queue: string[] = [];

const stripQueryStrings = (value: string): string => value.replace(/\?[^\s"')]*/g, '');

const deliver = async (body: string): Promise<void> => {
    try {
        await postKeepalive(ENDPOINT, body);
    } catch {
        // Offline: keep it for the `online` event. The cap on `seen` bounds the queue.
        queue.push(body);
    }
};

export function reportClientError({ kind, message, status, requestId }: ClientErrorReport): void {
    const text = stripQueryStrings(message).slice(0, MAX_MESSAGE) || 'Unknown error';
    const key = `${kind}:${status ?? ''}:${text}`;

    console.error(`[client] ${kind}`, text);

    if (seen.has(key) || seen.size >= MAX_REPORTS) {
        return;
    }

    seen.add(key);

    void deliver(
        JSON.stringify({
            kind,
            message: text,
            path: window.location.pathname,
            status: status ?? null,
            request_id: requestId ?? null,
        }),
    );
}

const describe = (value: unknown): string =>
    value instanceof Error ? `${value.name}: ${value.message}` : String(value);

/** Install the global listeners once, from the app entry. */
export function installClientErrorReporting(): void {
    window.addEventListener('error', (event) => {
        reportClientError({ kind: 'script', message: describe(event.error ?? event.message) });
    });

    window.addEventListener('unhandledrejection', (event) => {
        // A cancelled request is a decision, not a failure.
        if (event.reason instanceof DOMException && event.reason.name === 'AbortError') {
            return;
        }

        reportClientError({ kind: 'promise', message: describe(event.reason) });
    });

    window.addEventListener(REQUEST_FAILED_EVENT, (event) => {
        reportClientError((event as CustomEvent<ClientErrorReport>).detail);
    });

    window.addEventListener('online', () => {
        const pending = queue;
        queue = [];
        pending.forEach((body) => void deliver(body));
    });
}

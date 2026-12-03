import { HttpRequestError, NetworkError } from '@/lib/http';

/** Statuses that describe a passing condition rather than a refused request. */
const TRANSIENT_STATUSES: ReadonlySet<number> = new Set([408, 502, 503, 504]);

export const MAX_QUERY_RETRIES = 2;

/**
 * Retry reads only when trying again can change the answer: the connection
 * dropped or a gateway was briefly unavailable. A 4xx is a decision, a 500 is a
 * bug, and a timeout already waited its full bound.
 */
export function shouldRetryQuery(failureCount: number, error: unknown): boolean {
    if (failureCount >= MAX_QUERY_RETRIES) {
        return false;
    }

    return (
        error instanceof NetworkError ||
        (error instanceof HttpRequestError && TRANSIENT_STATUSES.has(error.status))
    );
}

export const queryRetryDelay = (attempt: number): number => Math.min(1_000 * 2 ** attempt, 8_000);

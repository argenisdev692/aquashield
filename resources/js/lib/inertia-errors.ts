import { useState } from 'react';
import { reportClientError } from '@/lib/client-log';

/**
 * Copy for an Inertia write that failed outside the validation path.
 *
 * Inertia calls `onError` only when the response carries `page.props.errors`
 * (a 422 redirect). Permission, missing-record, session, throttle and server
 * failures arrive through `onHttpException` / `onNetworkError` instead. Without
 * a handler they fall through to Inertia's generic error page — which a dialog
 * hides behind its own overlay — and the control the user acted on stops with
 * no explanation.
 *
 * Returning `false` from either callback cancels Inertia's own handling, so the
 * page keeps the record on screen and renders this copy in place.
 */
export const NETWORK_ERROR_COPY =
    'The request could not reach the server. Check your connection and try again.';

export function httpErrorCopy(status: number): string {
    switch (status) {
        case 401:
        case 419:
            return 'Your session expired. Reload the page and sign in again.';
        case 403:
            return 'You no longer have permission to do that. Refresh the page and try again.';
        case 404:
            return 'That record no longer exists. Refresh the list and try again.';
        case 409:
            return 'This record changed in another session. Refresh and try again.';
        case 423:
            return 'Confirm your password to continue.';
        case 429:
            return 'Too many attempts. Wait a minute and try again.';
        default:
            return status >= 500
                ? 'The server could not complete the action. Try again in a moment.'
                : 'The action could not be completed. Try again.';
    }
}

export const INTERRUPTED_COPY =
    'The action was interrupted before the server confirmed it. Check the record before trying again.';

/**
 * Spread into an Inertia write so every way it can fail is reported in place:
 * a 422 bag, an HTTP failure or a dropped network.
 */
export const writeFailureHandlers = (
    report: (message: string) => void,
    fallback = 'The action could not be completed. Try again.',
) => ({
    onError: (errors: Record<string, string>): void => {
        report(Object.values(errors)[0] ?? fallback);
    },
    onHttpException: (response: { status: number }): false => {
        report(httpErrorCopy(response.status));

        return false;
    },
    onNetworkError: (error?: Error): false => {
        // A handled write never reaches the global `networkError` event, so it
        // is logged here.
        reportClientError('network', error, 'visit write');
        report(NETWORK_ERROR_COPY);

        return false;
    },
});

/**
 * The same handlers for a form that keeps its own alert. A 422 stays with the
 * fields, so only the failures outside validation are reported here.
 */
export function useWriteFailure() {
    const [failure, setFailure] = useState<string | null>(null);
    const { onHttpException, onNetworkError } = writeFailureHandlers(setFailure);
    const clear = (): void => setFailure(null);

    return {
        failure,
        clear,
        handlers: { onStart: clear, onHttpException, onNetworkError },
        /** For `useFocusFirstInvalid`, so that focus reaches the alert too. */
        focusErrors: (errors: Partial<Record<string, string>>): Partial<Record<string, string>> =>
            failure === null ? errors : { ...errors, request: failure },
    };
}

/**
 * `writeFailureHandlers` plus the race it does not cover. Inertia cancels an
 * in-flight write when another visit starts (a debounced search, browser Back).
 * The server may or may not have applied it, so silence would be a lie.
 */
export const interruptibleWriteHandlers = (
    report: (message: string) => void,
    fallback?: string,
) => ({
    ...writeFailureHandlers(report, fallback),
    onCancel: (): void => report(INTERRUPTED_COPY),
});

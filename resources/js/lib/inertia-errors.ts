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

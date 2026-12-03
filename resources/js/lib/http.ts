/**
 * Browser transport helpers shared by module hooks.
 *
 * Laravel's `PreventRequestForgery` accepts the same `X-XSRF-TOKEN` header that
 * Inertia's own client sends, so plain `fetch` calls (multipart uploads and
 * JSON token flows) do not need a second CSRF mechanism.
 */
export function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match?.[1] === undefined ? '' : decodeURIComponent(match[1]);
}

/**
 * The session's `auth.password_confirmed_at` is missing or stale.
 *
 * `password.confirm` answers a JSON request with 423, and an HTML request with a
 * redirect to `/user/confirm-password`. Either shape means "ask the user for the
 * password (or a passkey) and retry".
 */
export class PasswordConfirmationRequiredError extends Error {
    constructor(message = 'Confirm your password to continue.') {
        super(message);
        this.name = 'PasswordConfirmationRequiredError';
    }
}

/** A non-2xx JSON response, with Laravel's 422 field bag when present. */
export class HttpRequestError extends Error {
    readonly status: number;
    readonly fieldErrors: Readonly<Record<string, string>>;

    constructor(message: string, status = 0, fieldErrors: Readonly<Record<string, string>> = {}) {
        super(message);
        this.name = 'HttpRequestError';
        this.status = status;
        this.fieldErrors = fieldErrors;
    }
}

/** `fetch` rejected: the request never produced a response. */
export class NetworkError extends HttpRequestError {
    constructor(message = 'The server could not be reached. Check your connection and try again.') {
        super(message, 0);
        this.name = 'NetworkError';
    }
}

/**
 * Fire-and-forget JSON POST that survives the page being closed. The browser
 * error reporter uses it; it deliberately announces no failure of its own.
 */
export const postKeepalive = (path: string, body: string): Promise<Response> =>
    fetch(path, {
        method: 'POST',
        credentials: 'same-origin',
        keepalive: true,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body,
    });

/** Name of the DOM event that carries a failed request to the reporter. */
export const REQUEST_FAILED_EVENT = 'aq:request-failed';

/**
 * Failures worth a server log line. Announced as a DOM event so the transport
 * does not depend on the reporter (see `lib/client-log.ts`).
 */
const announceFailure = (
    kind: 'network' | 'http',
    path: string,
    status: number,
    requestId: string | null = null,
): void => {
    if (typeof window === 'undefined') {
        return;
    }

    const route = path.split('?')[0] ?? path;
    const cause = kind === 'network' ? 'No response from' : `HTTP ${status} from`;

    window.dispatchEvent(
        new CustomEvent(REQUEST_FAILED_EVENT, {
            detail: { kind, message: `${cause} ${route}`, status, requestId },
        }),
    );
};

export interface JsonRequestOptions {
    method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
    body?: unknown;
    signal?: AbortSignal;
    /**
     * Per-call bound for a known-slow endpoint (AI research, for example).
     * Defaults to `DEFAULT_REQUEST_TIMEOUT_MS`; the outer bound is never
     * removed, only widened for a call whose server timeout is documented.
     */
    timeoutMs?: number;
}

/**
 * A hung JSON request must not leave a security control pending forever.
 * Every caller can still narrow this with its own signal; the timeout is the
 * outer bound, not a replacement for cancellation.
 */
export const DEFAULT_REQUEST_TIMEOUT_MS = 30_000;

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null;

const fieldErrorsFrom = (payload: unknown): Record<string, string> => {
    if (!isRecord(payload) || !isRecord(payload.errors)) {
        return {};
    }

    const errors: Record<string, string> = {};

    for (const [field, value] of Object.entries(payload.errors)) {
        const message = Array.isArray(value) ? value[0] : value;

        if (typeof message === 'string' && message !== '') {
            errors[field] = message;
        }
    }

    return errors;
};

const messageFrom = (payload: unknown): string | null => {
    if (isRecord(payload) && typeof payload.message === 'string' && payload.message !== '') {
        return payload.message;
    }

    return null;
};

/**
 * JSON in, JSON out, with the three framework shapes a security panel must tell
 * apart: password confirmation, validation errors, and an expired session.
 *
 * The caller owns the user-facing copy and the error class; this function owns
 * the transport.
 */
export async function requestJson(
    path: string,
    options: JsonRequestOptions = {},
): Promise<unknown> {
    const method = options.method ?? 'GET';
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    if (method !== 'GET') {
        headers['X-XSRF-TOKEN'] = xsrfToken();
    }

    if (options.body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    const timeout = AbortSignal.timeout(options.timeoutMs ?? DEFAULT_REQUEST_TIMEOUT_MS);
    const signal =
        options.signal === undefined ? timeout : AbortSignal.any([options.signal, timeout]);

    let response: Response;

    try {
        response = await fetch(path, {
            method,
            credentials: 'same-origin',
            headers,
            body: options.body === undefined ? undefined : JSON.stringify(options.body),
            signal,
        });
    } catch (caught) {
        if (caught instanceof DOMException && caught.name === 'TimeoutError') {
            announceFailure('network', path, 0);

            throw new HttpRequestError('The request timed out. Try again.', 0);
        }

        // `fetch` signals a dropped connection with a TypeError. An abort stays
        // an abort so the caller can ignore it.
        if (caught instanceof TypeError) {
            announceFailure('network', path, 0);

            throw new NetworkError();
        }

        throw caught;
    }

    // A JSON request hits `RequirePassword`'s 423 branch. An HTML request is
    // redirected to the confirmation screen and `fetch` follows it, so `ok` can
    // be true while the body is a page.
    if (response.status === 423) {
        throw new PasswordConfirmationRequiredError();
    }

    if (response.redirected) {
        const redirectPath = new URL(response.url, window.location.origin).pathname;

        if (redirectPath === '/user/confirm-password') {
            throw new PasswordConfirmationRequiredError();
        }

        throw new HttpRequestError('Your session expired. Reload the page and sign in again.');
    }

    if (!response.ok) {
        const payload: unknown = await response.json().catch(() => null);

        /*
         * Laravel puts the exception message in `message` when APP_DEBUG is on.
         * A 5xx is never a message the user can act on, and printing it would
         * leak internals into an alert region (OWASP A10 / frontend SKILL §14).
         * Every 4xx here is app-authored copy (validation, throttle, password
         * confirmation), so those keep the server's wording.
         */
        const serverMessage = response.status >= 500 ? null : messageFrom(payload);

        if (response.status >= 500) {
            const requestId = response.headers?.get('X-Request-Id') ?? null;
            announceFailure('http', path, response.status, requestId);
        }

        throw new HttpRequestError(
            serverMessage ?? 'The request could not be completed. Try again.',
            response.status,
            fieldErrorsFrom(payload),
        );
    }

    const text = await response.text();

    if (text.trim() === '') {
        return null;
    }

    try {
        return JSON.parse(text) as unknown;
    } catch {
        return null;
    }
}

export interface DownloadedFile {
    blob: Blob;
    filename: string | null;
}

const filenameFrom = (header: string | null): string | null => {
    if (header === null || header === '') {
        return null;
    }

    const utf8 = /filename\*=UTF-8''([^;]+)/i.exec(header);

    if (utf8?.[1] !== undefined) {
        try {
            return decodeURIComponent(utf8[1].replace(/^"|"$/g, ''));
        } catch {
            return null;
        }
    }

    return /filename="?([^";]+)"?/i.exec(header)?.[1] ?? null;
};

/** A streamed export that never answers must not leave the toolbar spinning. */
const DOWNLOAD_TIMEOUT_MS = 60_000;

/**
 * Download a streamed file without leaving the SPA.
 *
 * The export routes answer `Content-Disposition: attachment`, but a plain
 * anchor turns every refusal (422 row cap, 429 throttle, expired session) into
 * a top-level error page. Fetching the bytes keeps the table mounted; the
 * caller renders the message in its own alert region.
 */
export async function downloadFile(path: string, signal?: AbortSignal): Promise<DownloadedFile> {
    /*
     * The caller can abort a download when it unmounts or starts a newer one;
     * the timeout still guards a stream that never answers.
     */
    const timeout = AbortSignal.timeout(DOWNLOAD_TIMEOUT_MS);
    const combined = signal === undefined ? timeout : AbortSignal.any([signal, timeout]);
    const response = await fetch(path, {
        method: 'GET',
        credentials: 'same-origin',
        headers: { Accept: 'application/json, application/octet-stream' },
        signal: combined,
    });

    if (response.redirected) {
        throw new HttpRequestError('Your session expired. Reload the page and sign in again.', 401);
    }

    if (!response.ok) {
        const payload: unknown = await response.json().catch(() => null);
        // Same rule as `requestJson`: never surface a 5xx exception message.
        const serverMessage = response.status >= 500 ? null : messageFrom(payload);

        throw new HttpRequestError(
            serverMessage ??
                (response.status === 429
                    ? 'Too many downloads. Wait a minute and try again.'
                    : 'The file could not be generated. Try again.'),
            response.status,
            fieldErrorsFrom(payload),
        );
    }

    return {
        blob: await response.blob(),
        filename: filenameFrom(response.headers.get('Content-Disposition')),
    };
}

import { useRef, useState } from 'react';
import { useAbortOnUnmount } from '@/lib/abort';
import { xsrfToken } from '@/lib/http';

export type EmailCodeStep = 'email' | 'code';

export interface EmailCodeLoginResult {
    redirect: string;
    two_factor: boolean;
}

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null;

const isTimeout = (value: unknown): boolean =>
    value instanceof DOMException && value.name === 'TimeoutError';

const errorMessage = (payload: unknown, status: number): string => {
    // A 5xx body may carry an exception message; never surface it (same rule
    // as lib/http.ts).
    if (status < 500 && isRecord(payload)) {
        const errors = payload.errors;

        if (isRecord(errors)) {
            for (const value of Object.values(errors)) {
                if (Array.isArray(value) && typeof value[0] === 'string') {
                    return value[0];
                }
            }
        }

        if (typeof payload.message === 'string' && payload.message !== '') {
            return payload.message;
        }
    }

    return status === 429
        ? 'Too many attempts. Wait a minute and try again.'
        : 'The sign-in code could not be processed. Try again.';
};

const isLoginResult = (value: unknown): value is EmailCodeLoginResult =>
    isRecord(value) && typeof value.redirect === 'string' && typeof value.two_factor === 'boolean';

async function post(
    url: string,
    body: Record<string, string>,
    signal: AbortSignal,
): Promise<Response> {
    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify(body),
        // The send/verify pair is a small JSON request; a hung socket must not
        // leave the "Send/Verify" button spinning forever.
        signal: AbortSignal.any([signal, AbortSignal.timeout(15_000)]),
    });
}

/**
 * Email-code login for the login page tabs and the dedicated OTP page.
 *
 * The server keeps the address in the session between send and verify; this
 * hook only mirrors the step for the UI and never stores the code.
 *
 * Each call owns an `AbortController`: starting a second attempt or unmounting
 * the card cancels the previous request, so a late response cannot change the
 * step or overwrite a newer error.
 */
export function useEmailCodeLogin() {
    const [step, setStep] = useState<EmailCodeStep>('email');
    const [email, setEmail] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [sending, setSending] = useState(false);
    const [verifying, setVerifying] = useState(false);

    const request = useRef<AbortController | null>(null);

    useAbortOnUnmount(request);

    const begin = (): AbortController => {
        request.current?.abort();

        const controller = new AbortController();
        request.current = controller;

        return controller;
    };

    const send = async (address: string): Promise<boolean> => {
        const controller = begin();
        setSending(true);
        setError(null);

        try {
            const response = await post('/login/otp', { email: address }, controller.signal);

            if (controller.signal.aborted) {
                return false;
            }

            if (!response.ok) {
                const payload: unknown = await response.json().catch(() => null);
                setError(errorMessage(payload, response.status));

                return false;
            }

            setEmail(address);
            setStep('code');

            return true;
        } catch (caught) {
            if (controller.signal.aborted) {
                return false;
            }

            setError(
                isTimeout(caught)
                    ? 'The request timed out. Check your connection and try again.'
                    : 'The network request failed. Check your connection and try again.',
            );

            return false;
        } finally {
            if (request.current === controller) {
                request.current = null;
                setSending(false);
            }
        }
    };

    const verify = async (code: string): Promise<EmailCodeLoginResult | null> => {
        const controller = begin();
        setVerifying(true);
        setError(null);

        try {
            const response = await post('/login/otp/verify', { code }, controller.signal);

            if (controller.signal.aborted) {
                return null;
            }

            const payload: unknown = await response.json().catch(() => null);

            if (!response.ok) {
                setError(errorMessage(payload, response.status));

                return null;
            }

            if (!isLoginResult(payload)) {
                setError('The server returned an unexpected response.');

                return null;
            }

            return payload;
        } catch (caught) {
            if (controller.signal.aborted) {
                return null;
            }

            setError(
                isTimeout(caught)
                    ? 'The request timed out. Check your connection and try again.'
                    : 'The network request failed. Check your connection and try again.',
            );

            return null;
        } finally {
            if (request.current === controller) {
                request.current = null;
                setVerifying(false);
            }
        }
    };

    const reset = (): void => {
        request.current?.abort();
        request.current = null;
        setStep('email');
        setEmail('');
        setError(null);
        setSending(false);
        setVerifying(false);
    };

    const dismissError = (): void => setError(null);

    return { step, email, error, sending, verifying, send, verify, reset, dismissError };
}

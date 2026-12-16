// @vitest-environment jsdom
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';
import { pageProps, submitted } from '@/test/inertiaDouble';

/**
 * The seven Fortify screens: structure, the failures a 422 does not cover, and
 * where focus lands after a refused attempt.
 */
vi.mock('@inertiajs/react', () => import('@/test/inertiaDouble'));

import ConfirmPassword from './ConfirmPassword';
import ForgotPassword from './ForgotPassword';
import Login from './Login';
import OtpLogin from './OtpLogin';
import ResetPassword from './ResetPassword';
import TwoFactorChallenge from './TwoFactorChallenge';
import VerifyEmail from './VerifyEmail';

const mount = (page: ReactNode) =>
    render(<QueryClientProvider client={new QueryClient()}>{page}</QueryClientProvider>);

const type = (label: string | RegExp, value: string): void => {
    fireEvent.change(screen.getByLabelText(label, { selector: 'input' }), { target: { value } });
};

/* A browser focuses the button that was clicked; jsdom has to be told. */
const press = (name: string): void => {
    const button = screen.getByRole('button', { name });
    button.focus();
    fireEvent.click(button);
};

/** The server answers the last visit with a non-Inertia status. */
const refuse = (status: number): void => {
    act(() => {
        const options = submitted.mock.lastCall?.[2];
        options?.onStart?.();
        options?.onHttpException?.({ status });
    });
};

beforeEach(() => {
    for (const key of Object.keys(pageProps)) {
        delete pageProps[key];
    }

    Object.assign(pageProps, {
        canResetPassword: true,
        status: null,
        email: null,
        token: 'token',
        authIdle: null,
        cookieConsent: null,
    });
    submitted.mockClear();
    vi.stubGlobal('matchMedia', () => ({ matches: true }));
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

describe('auth screens', () => {
    it.each([
        ['Login', <Login key="login" />],
        ['OtpLogin', <OtpLogin key="otp" />],
        ['TwoFactorChallenge', <TwoFactorChallenge key="two-factor" />],
        ['ForgotPassword', <ForgotPassword key="forgot" />],
        ['ResetPassword', <ResetPassword key="reset" />],
        ['ConfirmPassword', <ConfirmPassword key="confirm" />],
        ['VerifyEmail', <VerifyEmail key="verify" />],
    ])('%s has no structural accessibility violations', async (_name, page) => {
        const { container } = mount(page);

        expect(screen.getByRole('heading', { level: 1 })).toBeTruthy();
        expect(await a11yViolations(container)).toEqual([]);
    });
});

describe('a refused request is explained on the form', () => {
    it.each([
        [
            'Login',
            <Login key="login" />,
            () => {
                type(/^Email/, 'ada@example.com');
                type(/^Password/, 'secret-pass');
                press('Sign in');
            },
        ],
        [
            'OtpLogin',
            <OtpLogin key="otp" />,
            () => {
                type(/^Email/, 'ada@example.com');
                press('Send sign-in code');
            },
        ],
        [
            'TwoFactorChallenge',
            <TwoFactorChallenge key="two-factor" />,
            () => {
                type('Authentication code digit 1 of 6', '123456');
                press('Verify and sign in');
            },
        ],
        [
            'ForgotPassword',
            <ForgotPassword key="forgot" />,
            () => {
                type(/^Email/, 'ada@example.com');
                press('Email password reset link');
            },
        ],
        [
            'ResetPassword',
            <ResetPassword key="reset" />,
            () => {
                type(/^Email/, 'ada@example.com');
                type(/^New password/, 'secret-pass');
                type(/^Confirm password/, 'secret-pass');
                press('Reset password');
            },
        ],
        [
            'ConfirmPassword',
            <ConfirmPassword key="confirm" />,
            () => {
                type(/^Password/, 'secret-pass');
                press('Confirm');
            },
        ],
        ['VerifyEmail', <VerifyEmail key="verify" />, () => press('Resend verification email')],
    ])('%s shows a throttled attempt', (_name, page, submit) => {
        mount(page);
        submit();

        expect(submitted).toHaveBeenCalledTimes(1);
        refuse(429);

        expect(screen.getByRole('alert').textContent).toBe(
            'Too many attempts. Wait a minute and try again.',
        );
    });
});

describe('TwoFactorChallenge', () => {
    it('drops the old error when the visitor comes back to a transport', () => {
        mount(<TwoFactorChallenge />);
        press('Verify and sign in');
        expect(screen.getByRole('alert')).toBeTruthy();

        press('Use a recovery code');
        press('Use your authenticator app');

        expect(screen.queryByRole('alert')).toBeNull();
    });
});

describe('status messages', () => {
    it('keeps the live region mounted before there is anything to say', () => {
        mount(<ForgotPassword />);

        expect(screen.getByRole('status').textContent).toBe('');
    });
});

describe('email-code sign-in', () => {
    const answer = (status: number, body: unknown) =>
        new Response(JSON.stringify(body), { status });

    const openCodeStep = async (): Promise<void> => {
        mount(<Login />);
        press('Email me a sign-in code');
        type(/^Email/, 'ada@example.com');

        await act(async () => press('Send sign-in code'));
    };

    it('ties a refused code to the code field and focuses it', async () => {
        vi.stubGlobal(
            'fetch',
            vi
                .fn<() => Promise<Response>>()
                .mockResolvedValueOnce(answer(202, {}))
                .mockResolvedValueOnce(
                    answer(422, { errors: { code: ['That code is invalid or has expired.'] } }),
                ),
        );

        await openCodeStep();
        type('Sign-in code digit 1 of 6', '000000');
        await act(async () => press('Verify and sign in'));

        const first = screen.getByLabelText('Sign-in code digit 1 of 6');
        const message = screen.getByRole('alert');

        expect(message.textContent).toBe('That code is invalid or has expired.');
        expect(first.getAttribute('aria-invalid')).toBe('true');
        expect(first.getAttribute('aria-describedby')).toBe(message.id);
        expect(document.activeElement).toBe(first);
    });

    it('never prints the body of a server error', async () => {
        vi.stubGlobal(
            'fetch',
            vi
                .fn<() => Promise<Response>>()
                .mockResolvedValueOnce(answer(500, { message: 'SQLSTATE[42S02] users' })),
        );

        await openCodeStep();

        expect(screen.getByRole('alert').textContent).toBe(
            'The sign-in code could not be processed. Try again.',
        );
    });
});

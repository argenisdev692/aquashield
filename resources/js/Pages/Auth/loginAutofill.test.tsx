// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { pageProps, submitted } from '@/test/inertiaDouble';

/** The browser's autofill request has to outlive every refused attempt. */
const passkey = vi.hoisted(() => ({
    startAutofill: vi.fn<() => Promise<null>>(),
    cancelAutofill: vi.fn<() => void>(),
    signIn: vi.fn<() => Promise<null>>(),
}));

vi.mock('@inertiajs/react', () => import('@/test/inertiaDouble'));
vi.mock('@/Modules/Auth/hooks/usePasskeyLogin', () => ({
    usePasskeyLogin: () => ({
        ...passkey,
        authenticating: false,
        error: null,
        clearError: () => undefined,
    }),
}));

import Login from './Login';

beforeEach(() => {
    Object.assign(pageProps, { canResetPassword: true, authIdle: null, cookieConsent: null });
    passkey.startAutofill.mockReset().mockResolvedValue(null);
    passkey.signIn.mockReset().mockResolvedValue(null);
    passkey.cancelAutofill.mockReset();
    submitted.mockClear();
    vi.stubGlobal('matchMedia', () => ({ matches: true }));
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

describe('Login passkey autofill', () => {
    it('starts again after a passkey prompt that ended without a sign-in', async () => {
        render(<Login />);
        expect(passkey.startAutofill).toHaveBeenCalledTimes(1);

        await act(async () => {
            fireEvent.click(screen.getByRole('button', { name: 'Sign in with a passkey' }));
        });

        expect(passkey.startAutofill).toHaveBeenCalledTimes(2);
    });

    it('starts again after a refused password', () => {
        render(<Login />);
        const fill = (label: RegExp, value: string): void => {
            fireEvent.change(screen.getByLabelText(label, { selector: 'input' }), {
                target: { value },
            });
        };

        fill(/^Email/, 'ada@example.com');
        fill(/^Password/, 'wrong-pass');
        fireEvent.click(screen.getByRole('button', { name: 'Sign in' }));
        expect(passkey.startAutofill).toHaveBeenCalledTimes(1);

        act(() => {
            submitted.mock.lastCall?.[2]?.onError?.();
        });

        expect(passkey.startAutofill).toHaveBeenCalledTimes(2);
    });
});

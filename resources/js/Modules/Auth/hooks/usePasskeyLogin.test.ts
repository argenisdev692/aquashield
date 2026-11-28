// @vitest-environment jsdom
import { act, cleanup, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const webauthn = vi.hoisted(() => ({ supported: true }));

vi.mock('@/lib/webauthn', () => ({
    isWebAuthnSupported: () => webauthn.supported,
    parseVerificationOptions: () => ({ challenge: new Uint8Array(), rpId: 'localhost' }),
    serialiseAssertion: () => ({}),
}));

vi.mock('@/lib/http', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/http')>()),
    xsrfToken: () => 'test-token',
}));

import { usePasskeyLogin } from './usePasskeyLogin';

type MockResponse = { ok: boolean; status: number; json: () => Promise<unknown> };

const fetchMock = vi.fn<() => Promise<MockResponse>>();

beforeEach(() => {
    webauthn.supported = true;
    fetchMock.mockReset();
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

describe('usePasskeyLogin', () => {
    it('reports a throttled challenge and clears the pending state', async () => {
        fetchMock.mockResolvedValueOnce({
            ok: false,
            status: 429,
            json: async () => null,
        });

        const { result } = renderHook(() => usePasskeyLogin());

        let outcome: Awaited<ReturnType<typeof result.current.signIn>> = null;

        await act(async () => {
            outcome = await result.current.signIn();
        });

        expect(outcome).toBeNull();
        expect(result.current.error).toBe('Too many attempts. Wait a minute and try again.');
        expect(result.current.authenticating).toBe(false);
    });

    it('does not start conditional UI when the browser has no WebAuthn', async () => {
        webauthn.supported = false;

        const { result } = renderHook(() => usePasskeyLogin());

        await act(async () => {
            await expect(result.current.startAutofill()).resolves.toBeNull();
        });

        expect(fetchMock).not.toHaveBeenCalled();
    });
});

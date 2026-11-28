// @vitest-environment jsdom
import { act, cleanup, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/http', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/http')>()),
    xsrfToken: () => 'test-token',
}));

import { useEmailCodeLogin } from './useEmailCodeLogin';

type MockResponse = {
    ok: boolean;
    status: number;
    json: () => Promise<unknown>;
};

const jsonResponse = (payload: unknown, status = 200): MockResponse => ({
    ok: status >= 200 && status < 300,
    status,
    json: async () => payload,
});

const fetchMock = vi.fn<() => Promise<MockResponse>>();

beforeEach(() => {
    fetchMock.mockReset();
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

describe('useEmailCodeLogin', () => {
    it('moves to the code step after a successful send', async () => {
        fetchMock.mockResolvedValueOnce(jsonResponse({ message: 'sent' }, 202));

        const { result } = renderHook(() => useEmailCodeLogin());

        await act(async () => {
            await result.current.send('ada@example.com');
        });

        expect(result.current.step).toBe('code');
        expect(result.current.email).toBe('ada@example.com');
        expect(result.current.sending).toBe(false);
        expect(fetchMock).toHaveBeenCalledWith(
            '/login/otp',
            expect.objectContaining({ method: 'POST' }),
        );
    });

    it('surfaces the first field error from a 422 verify', async () => {
        fetchMock.mockResolvedValueOnce(
            jsonResponse({ errors: { code: ['That code is invalid or has expired.'] } }, 422),
        );

        const { result } = renderHook(() => useEmailCodeLogin());

        await act(async () => {
            await result.current.verify('000000');
        });

        expect(result.current.error).toBe('That code is invalid or has expired.');
        expect(result.current.verifying).toBe(false);
    });

    it('returns the redirect payload from a successful verify', async () => {
        fetchMock.mockResolvedValueOnce(
            jsonResponse({ redirect: '/dashboard', two_factor: false }),
        );

        const { result } = renderHook(() => useEmailCodeLogin());

        let verification: Awaited<ReturnType<typeof result.current.verify>> = null;

        await act(async () => {
            verification = await result.current.verify('123456');
        });

        expect(verification).toEqual({ redirect: '/dashboard', two_factor: false });
    });
});

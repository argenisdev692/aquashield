// @vitest-environment jsdom
import type { ReactNode } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, renderHook, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const requestJson = vi.hoisted(() =>
    vi.fn<(path: string, options?: { method?: string }) => Promise<unknown>>(),
);

vi.mock('@/lib/http', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/http')>()),
    requestJson,
}));

vi.mock('@inertiajs/react', () => ({
    router: { reload: vi.fn<() => void>() },
}));

import { useTwoFactorSettings } from './useTwoFactorSettings';

const wrapper = ({ children }: { children: ReactNode }) => {
    const client = new QueryClient({
        defaultOptions: {
            queries: { retry: false },
            mutations: { retry: false },
        },
    });

    return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
};

afterEach(() => {
    cleanup();
    requestJson.mockReset();
});

describe('useTwoFactorSettings recovery codes', () => {
    it('does not resolve the regeneration until the new codes are loaded', async () => {
        requestJson.mockImplementation((path: string, options?: { method?: string }) => {
            if (path === '/user/two-factor-recovery-codes' && options?.method === 'POST') {
                return Promise.resolve(null);
            }

            if (path === '/user/two-factor-recovery-codes') {
                return Promise.resolve(['new-1', 'new-2']);
            }

            return Promise.resolve(null);
        });

        const { result } = renderHook(
            () => useTwoFactorSettings({ enabled: false, confirmed: false }),
            { wrapper },
        );

        await act(async () => {
            await result.current.regenerateRecoveryCodes();
        });

        await waitFor(() => {
            expect(result.current.recoveryCodes).toEqual(['new-1', 'new-2']);
        });
    });

    it('rejects when the refetch fails instead of reporting success', async () => {
        requestJson.mockImplementation((path: string, options?: { method?: string }) => {
            if (path === '/user/two-factor-recovery-codes' && options?.method === 'POST') {
                return Promise.resolve(null);
            }

            if (path === '/user/two-factor-recovery-codes') {
                return Promise.reject(new Error('refetch failed'));
            }

            return Promise.resolve(null);
        });

        const { result } = renderHook(
            () => useTwoFactorSettings({ enabled: false, confirmed: false }),
            { wrapper },
        );

        await act(async () => {
            await expect(result.current.regenerateRecoveryCodes()).rejects.toThrow(
                'refetch failed',
            );
        });
    });
});

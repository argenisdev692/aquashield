// @vitest-environment jsdom
import { act, cleanup, renderHook } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { PasswordConfirmationRequiredError } from '@/lib/http';

const { requestJson, reload } = vi.hoisted(() => ({
    requestJson: vi.fn<(path: string, options?: { method?: string }) => Promise<unknown>>(),
    reload: vi.fn<(options: { only: string[] }) => void>(),
}));

vi.mock('@/lib/http', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/http')>()),
    requestJson,
}));
vi.mock('@inertiajs/react', () => ({ router: { reload } }));

import { usePasskeys } from './usePasskeys';

afterEach(() => {
    cleanup();
    requestJson.mockReset();
    reload.mockReset();
});

describe('usePasskeys', () => {
    it('reloads only the passkey props after a removal', async () => {
        requestJson.mockResolvedValue(null);
        const { result } = renderHook(() => usePasskeys());

        await act(async () => {
            await result.current.remove(7);
        });

        expect(requestJson).toHaveBeenCalledWith('/user/passkeys/7', expect.anything());
        expect(reload).toHaveBeenCalledWith({
            only: ['passkeys', 'passkeysCount', 'passkeyPrompt', 'flash'],
        });
        expect(result.current.removingId).toBeNull();
    });

    it('turns a stale password confirmation into its own code', async () => {
        requestJson.mockRejectedValue(new PasswordConfirmationRequiredError());
        const { result } = renderHook(() => usePasskeys());

        await act(async () => {
            await expect(result.current.remove(7)).rejects.toMatchObject({
                code: 'password-required',
            });
        });

        expect(reload).not.toHaveBeenCalled();
    });

    it('refuses to enrol where the browser has no WebAuthn', async () => {
        const { result } = renderHook(() => usePasskeys());

        await act(async () => {
            await expect(result.current.add('Phone')).rejects.toMatchObject({
                code: 'unsupported',
            });
        });

        expect(requestJson).not.toHaveBeenCalled();
    });
});

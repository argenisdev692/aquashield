// @vitest-environment jsdom
import { act, cleanup, renderHook } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const requestJson = vi.hoisted(() => vi.fn<(path: string) => Promise<unknown>>());

vi.mock('@/lib/http', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/http')>()),
    requestJson,
}));

import { usePasskeyPrompt } from './usePasskeyPrompt';

const dismiss = async () => {
    const rendered = renderHook(() => usePasskeyPrompt());

    await act(async () => {
        await rendered.result.current.dismiss();
    });

    return rendered.result;
};

afterEach(() => {
    cleanup();
    requestJson.mockReset();
});

describe('usePasskeyPrompt', () => {
    it('hides the prompt once the server has recorded the answer', async () => {
        requestJson.mockResolvedValue(null);

        expect((await dismiss()).current.visible).toBe(false);
    });

    it('keeps the prompt when the answer was not saved', async () => {
        requestJson.mockRejectedValue(new Error('offline'));

        const result = await dismiss();

        expect(result.current.visible).toBe(true);
        expect(result.current.error).not.toBeNull();
    });
});

// @vitest-environment jsdom
import { act, cleanup, renderHook } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const reload = vi.hoisted(() => vi.fn<(options: { only: string[] }) => void>());

vi.mock('@inertiajs/react', () => ({ router: { reload } }));

import { useProfilePhotoUpload } from './useProfilePhotoUpload';

const photo = new File(['x'], 'me.webp', { type: 'image/webp' });

const uploadAgainst = async (response: () => Promise<Response>) => {
    vi.stubGlobal('fetch', vi.fn<() => Promise<Response>>().mockImplementation(response));
    const rendered = renderHook(() => useProfilePhotoUpload());

    await act(async () => {
        await rendered.result.current.upload(photo);
    });

    return rendered.result;
};

const answer = (status: number, body: unknown) => () =>
    Promise.resolve(new Response(JSON.stringify(body), { status }));

afterEach(() => {
    cleanup();
    reload.mockReset();
    vi.unstubAllGlobals();
});

describe('useProfilePhotoUpload', () => {
    it('reloads the user once the photo is stored', async () => {
        const result = await uploadAgainst(answer(200, {}));

        expect(reload).toHaveBeenCalledWith({ only: ['user'] });
        expect(result.current.error).toBeNull();
    });

    it('shows the field message of a refused file', async () => {
        const result = await uploadAgainst(
            answer(422, { errors: { photo: ['The photo is too large.'] } }),
        );

        expect(result.current.error).toBe('The photo is too large.');
        expect(reload).not.toHaveBeenCalled();
    });

    it('does not print what the browser said about a dropped connection', async () => {
        const result = await uploadAgainst(() => Promise.reject(new TypeError('Failed to fetch')));

        expect(result.current.error).toBe('The profile photo could not be saved. Try again.');
    });

    it('never prints the body of a server error', async () => {
        const result = await uploadAgainst(answer(500, { message: 'S3 key invalid' }));

        expect(result.current.error).toBe('The profile photo could not be saved. Try again.');
    });
});

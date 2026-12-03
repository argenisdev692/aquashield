// @vitest-environment jsdom
import { act, cleanup, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import ConnectionNotice from '@/Components/ConnectionNotice';
import { a11yViolations } from '@/test/a11y';

type Listener = (event: { detail: unknown; preventDefault: () => void }) => void;

const listeners = new Map<string, Listener>();

vi.mock('@inertiajs/react', () => ({
    router: {
        on: (name: string, listener: Listener) => {
            listeners.set(name, listener);

            return () => listeners.delete(name);
        },
        visit: vi.fn<(url: string) => void>(),
    },
}));

const emit = (name: string, detail: unknown): void => {
    act(() => listeners.get(name)?.({ detail, preventDefault: () => undefined }));
};

const failVisit = (method: string): void => {
    emit('start', { visit: { method, url: new URL('http://localhost/users') } });
    emit('networkError', { error: new Error('offline') });
};

describe('ConnectionNotice', () => {
    beforeEach(() => {
        vi.stubGlobal(
            'fetch',
            vi.fn<typeof fetch>().mockResolvedValue(new Response(null, { status: 204 })),
        );
        vi.spyOn(console, 'error').mockImplementation(() => undefined);
    });

    afterEach(() => {
        cleanup();
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('offers a retry for a failed read', async () => {
        const { container } = render(<ConnectionNotice />);

        failVisit('get');

        expect(screen.getByRole('button', { name: 'Retry' })).toBeTruthy();
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('never offers to replay a failed write', () => {
        render(<ConnectionNotice />);

        failVisit('post');

        expect(screen.queryByRole('button', { name: 'Retry' })).toBeNull();
        expect(screen.getByRole('alert').textContent).toContain('Check whether your change');
    });
});

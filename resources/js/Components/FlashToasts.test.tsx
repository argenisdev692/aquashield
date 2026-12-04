// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, render, screen } from '@testing-library/react';

const { pageProps } = vi.hoisted(() => ({
    pageProps: { flash: { status: null as string | null, error: null as string | null } },
}));

vi.mock('@inertiajs/react', () => ({ usePage: () => ({ props: pageProps }) }));

import FlashToasts from './FlashToasts';
import Toaster, { toasts } from './Toaster';

afterEach(() => {
    act(() => toasts.close());
    cleanup();
});

describe('FlashToasts', () => {
    it('shows a flash once per flash cycle, however often the layout mounts', () => {
        pageProps.flash = { status: 'Post deleted.', error: null };
        render(<Toaster />);

        const first = render(<FlashToasts />);
        first.unmount();
        render(<FlashToasts />);

        expect(screen.getAllByText('Post deleted.')).toHaveLength(1);
    });

    it('shows a refused action', () => {
        pageProps.flash = { status: null, error: 'That record is locked.' };
        render(<Toaster />);
        render(<FlashToasts />);

        expect(screen.getAllByText('That record is locked.').length).toBeGreaterThan(0);
    });
});

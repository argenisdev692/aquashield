// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const { pageProps } = vi.hoisted(() => ({
    pageProps: {
        flash: { status: null as string | null, error: null as string | null },
    },
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: pageProps }),
}));

import FlashBanner from './FlashBanner';

beforeEach(() => {
    pageProps.flash = { status: null, error: null };
});

afterEach(cleanup);

describe('FlashBanner', () => {
    it('shows the same flash message again after a new flash cycle', () => {
        pageProps.flash.status = 'Post deleted.';
        const { rerender } = render(<FlashBanner />);

        expect(screen.getByText('Post deleted.')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Dismiss message' }));
        expect(screen.queryByText('Post deleted.')).toBeNull();

        pageProps.flash = { status: 'Post deleted.', error: null };
        rerender(<FlashBanner />);

        expect(screen.getByText('Post deleted.')).toBeTruthy();
    });
});

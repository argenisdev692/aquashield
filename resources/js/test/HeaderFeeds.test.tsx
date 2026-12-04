// @vitest-environment jsdom
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';

const { pageProps } = vi.hoisted(() => ({
    pageProps: { authPermissions: [] as string[] },
}));

vi.mock('@inertiajs/react', () => ({
    Link: ({ children, href }: { children?: ReactNode; href: string }) => (
        <a href={href}>{children}</a>
    ),
    usePage: () => ({ props: pageProps }),
}));

import HeaderFeeds from '@/Components/HeaderFeeds';

const fetchMock = vi.fn<typeof fetch>();

const renderFeeds = () =>
    render(
        <QueryClientProvider client={new QueryClient()}>
            <HeaderFeeds />
        </QueryClientProvider>,
    );

beforeEach(() => {
    fetchMock.mockReset().mockImplementation(() =>
        Promise.resolve(
            new Response(JSON.stringify({ count: 3, latest: [] }), {
                status: 200,
                headers: { 'Content-Type': 'application/json' },
            }),
        ),
    );
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

describe('HeaderFeeds', () => {
    it('asks for nothing and shows no menu without the list permissions', () => {
        pageProps.authPermissions = [];
        renderFeeds();

        expect(screen.queryByRole('button')).toBeNull();
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('counts what is waiting, for the allowed feed only', async () => {
        pageProps.authPermissions = ['VIEW_ANY_CONTACT_SUPPORT'];
        renderFeeds();

        expect(await screen.findByRole('button', { name: 'Contact inbox, 3 unread' })).toBeTruthy();
        expect(screen.queryByRole('button', { name: /New leads/ })).toBeNull();
        expect(fetchMock.mock.calls.map((call) => call[0])).toEqual(['/contact-supports/unread']);
    });
});

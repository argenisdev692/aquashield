// @vitest-environment jsdom
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen, within } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { a11yViolations } from '@/test/a11y';
import { pageProps } from '@/test/inertiaDouble';

vi.mock('@inertiajs/react', () => import('@/test/inertiaDouble'));

import Home from '@/Pages/Dashboard/Home';

beforeAll(() => {
    window.matchMedia = vi.fn<(query: string) => MediaQueryList>().mockImplementation(
        (query) =>
            ({
                matches: query.includes('64rem'),
                addEventListener: () => undefined,
                removeEventListener: () => undefined,
            }) as unknown as MediaQueryList,
    );
});

beforeEach(() => {
    Object.assign(pageProps, {
        authPermissions: [],
        canManageStaff: false,
        canManageAccess: false,
        user: null,
        passkeyPrompt: false,
    });
});

afterEach(cleanup);

const renderHome = () =>
    render(
        <QueryClientProvider client={new QueryClient()}>
            <Home />
        </QueryClientProvider>,
    );

describe('generic home', () => {
    it('links only the modules the account may open', async () => {
        pageProps.authPermissions = ['VIEW_ANY_CLAIM'];

        const { container } = renderHome();
        const main = within(screen.getByRole('main'));

        expect(main.getByRole('link', { name: 'Claims' }).getAttribute('href')).toBe('/claims');
        expect(main.getByRole('link', { name: 'Settings' })).toBeTruthy();
        expect(main.queryByRole('link', { name: 'Leads' })).toBeNull();
        expect(main.queryByRole('link', { name: 'Dashboard' })).toBeNull();
        expect(main.queryByText('No modules yet')).toBeNull();
        expect(screen.getAllByRole('heading', { level: 1 })).toHaveLength(1);
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('says so when the account has no module, and still offers its settings', async () => {
        const { container } = renderHome();
        const main = within(screen.getByRole('main'));

        expect(main.getByRole('heading', { name: 'No modules yet' })).toBeTruthy();
        expect(main.getByRole('link', { name: 'Settings' })).toBeTruthy();
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('offers a passkey only while the server says it is due', () => {
        pageProps.passkeyPrompt = true;

        renderHome();

        expect(screen.getByText('Add a passkey')).toBeTruthy();
    });
});

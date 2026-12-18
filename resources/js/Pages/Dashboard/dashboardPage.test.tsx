// @vitest-environment jsdom
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { a11yViolations } from '@/test/a11y';
import { pageProps } from '@/test/inertiaDouble';

vi.mock('@inertiajs/react', () => import('@/test/inertiaDouble'));

import Dashboard from '@/Pages/Dashboard';

const metric = { current: 3, previous: 1, series: [0, 1, 2] };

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
        columns: [],
        transitions: {},
        stats: { leads: metric, inspections: metric, won: metric, appointments: metric },
        canCreate: true,
        canViewLeads: true,
        canViewCalendar: true,
        options: { kinds: [], regions: [], statuses: [], sources: [] },
        leadOptions: { regions: [], owners: [] },
        range: 'last_30_days',
        rangeOptions: [{ value: 'last_30_days', label: 'Last 30 days' }],
        rangeFrom: '2026-11-19',
        rangeTo: '2026-12-18',
        errors: {},
    });
});

afterEach(cleanup);

describe('Dashboard page inside the app shell', () => {
    it('has one title, its landmarks and no structural violations', async () => {
        const { container } = render(
            <QueryClientProvider client={new QueryClient()}>
                <Dashboard />
            </QueryClientProvider>,
        );

        expect(screen.getAllByRole('heading', { level: 1 })).toHaveLength(1);
        expect(screen.getByRole('main')).toBeTruthy();
        expect(screen.getByRole('contentinfo')).toBeTruthy();
        expect(await a11yViolations(container)).toEqual([]);
    });
});

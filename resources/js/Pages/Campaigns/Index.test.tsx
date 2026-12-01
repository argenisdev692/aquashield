// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import type { CampaignIndexRow } from '@/Modules/Campaigns/types';
import CampaignsIndex from './Index';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, ...props }: ComponentProps<'a'> & { preserveScroll?: boolean }) => {
        const { preserveScroll, ...anchorProps } = props;
        void preserveScroll;

        return <a {...anchorProps}>{children}</a>;
    },
    router: { get: vi.fn<(url: string, data: unknown, options: unknown) => void>() },
    usePage: () => ({ props: {}, url: '/campaigns' }),
}));

vi.mock('@/Layouts/AppLayout', () => ({
    default: ({ children }: { children?: ReactNode }) => <main>{children}</main>,
}));

const row = (overrides: Partial<CampaignIndexRow> = {}): CampaignIndexRow => ({
    uuid: '0192f0c0-0000-7000-8000-000000000001',
    status: 'script_review',
    topic: 'Storm and hail damage — Houston',
    headline: null,
    funnelStage: 'tofu',
    platform: 'both',
    overallScoreAvg: null,
    qualityWarning: false,
    coverImageUrl: null,
    creatorName: 'Aqua Shield',
    createdAt: null,
    deletedAt: null,
    ...overrides,
});

const paginator = (
    data: CampaignIndexRow[],
    overrides: Partial<{
        current_page: number;
        last_page: number;
        total: number;
    }> = {},
) => ({
    data,
    current_page: 2,
    last_page: 3,
    total: 31,
    links: [
        { url: '/campaigns?page=1', label: '&laquo; Previous', active: false },
        { url: '/campaigns?page=1', label: '1', active: false },
        { url: '/campaigns?page=2', label: '2', active: true },
        { url: '/campaigns?page=3', label: '3', active: false },
        { url: '/campaigns?page=3', label: 'Next &raquo;', active: false },
    ],
    ...overrides,
});

afterEach(cleanup);

describe('Campaigns/Index', () => {
    it('renders the generated headline and the waiting copy for a null headline', () => {
        render(
            <CampaignsIndex
                campaigns={paginator([
                    row({ headline: 'A storm just hit your roof.' }),
                    row({
                        uuid: '0192f0c0-0000-7000-8000-000000000002',
                        topic: 'Second campaign',
                    }),
                ])}
                filters={{ search: null, status: null }}
            />,
        );

        expect(screen.getByText('A storm just hit your roof.')).toBeTruthy();
        expect(screen.getByText('The script is still being prepared.')).toBeTruthy();
    });

    it('renders the server pagination without slicing the rows', () => {
        render(
            <CampaignsIndex
                campaigns={paginator([row()])}
                filters={{ search: null, status: null }}
            />,
        );

        expect(screen.getByText(/Page 2 of 3/)).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Previous page' }).getAttribute('href')).toBe(
            '/campaigns?page=1',
        );
        expect(screen.getByRole('link', { name: 'Next page' }).getAttribute('href')).toBe(
            '/campaigns?page=3',
        );
    });

    it('renders the empty state when the page has no campaigns', () => {
        render(
            <CampaignsIndex
                campaigns={paginator([], { current_page: 1, last_page: 1, total: 0 })}
                filters={{ search: null, status: null }}
            />,
        );

        expect(screen.getByText('No campaigns yet')).toBeTruthy();
        expect(screen.queryByLabelText('Campaign pages')).toBeNull();
    });

    it('renders the URL-owned filter bar', () => {
        render(
            <CampaignsIndex
                campaigns={paginator([row()])}
                filters={{ search: 'roof', status: 'failed' }}
            />,
        );

        expect(screen.getByRole('form', { name: 'Campaign filters' })).toBeTruthy();
        expect((screen.getByLabelText('Search') as HTMLInputElement).value).toBe('roof');
        expect(screen.getByLabelText('Filter campaigns by status')).toBeTruthy();
    });

    it('distinguishes an empty workspace from an empty filter result', () => {
        render(
            <CampaignsIndex
                campaigns={paginator([], { current_page: 1, last_page: 1, total: 0 })}
                filters={{ search: 'roof', status: null }}
            />,
        );

        expect(screen.getByText('No campaigns match these filters')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Clear filters' })).toBeTruthy();
        expect(screen.getByText(/match the current view/)).toBeTruthy();
    });
});

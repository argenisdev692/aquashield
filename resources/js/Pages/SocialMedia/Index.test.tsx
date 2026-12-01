// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import SocialMediaIndex from './Index';

const { pageProps, list, exporter, router } = vi.hoisted(() => {
    const row = {
        uuid: '018f0000-0000-7000-8000-000000000001',
        topic: 'Storm season roof inspection',
        status: 'ready',
        business_goal: 'leads',
        funnel_stage: 'mofu',
        language: 'en',
        provider: 'openai',
        overall_score_avg: 82,
        all_scores_pass: true,
        quality_warning: false,
        cover_image_url: 'https://cdn.example.test/cover.jpg',
        scheduled_at: null,
        published_at: null,
        created_at: '2026-11-30T12:00:00+00:00',
        author_name: 'Ana',
        is_suspended: false,
    };

    return {
        pageProps: {
            content: {
                data: [row],
                meta: { current_page: 1, per_page: 15, total: 1, last_page: 2 },
            } as Modules.SocialMedia.Application.DTOs.SocialMediaContentCollectionData,
            canCreate: true,
            canView: true,
            canDelete: true,
            canRestore: true,
            canPublish: true,
            canExport: true,
            canBulkDelete: true,
            canBulkRestore: true,
        },
        list: {
            filters: { search: '', status: '', dateFrom: '', dateTo: '', page: 1 },
            exportFilters: { search: '', status: '' },
            pending: false,
            error: null,
            applyFilters:
                vi.fn<
                    (values: {
                        search: string;
                        status: string;
                        dateFrom: string;
                        dateTo: string;
                    }) => void
                >(),
            clearFilters: vi.fn<() => void>(),
            setPage: vi.fn<(page: number) => void>(),
            refresh: vi.fn<() => void>(),
        },
        exporter: {
            queue: {
                isPending: false,
                error: null,
                mutate: vi.fn<(input: Record<string, string>) => void>(),
            },
            status: {
                data: undefined,
                isError: false,
                error: null,
                refetch: vi.fn<() => Promise<unknown>>(),
            },
            reset: vi.fn<() => void>(),
        },
        router: {
            post: vi.fn<(url: string, data: unknown, options: unknown) => void>(),
            delete: vi.fn<(url: string, options: unknown) => void>(),
        },
    };
});

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href, ...props }: ComponentProps<'a'>) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router,
    usePage: () => ({ props: pageProps, url: '/social-media' }),
}));

vi.mock('@/Layouts/AppLayout', () => ({
    default: ({
        children,
        actions,
    }: {
        title: string;
        actions?: ReactNode;
        children?: ReactNode;
    }) => (
        <main>
            {actions}
            {children}
        </main>
    ),
}));

vi.mock('@/Modules/SocialMedia/hooks/useSocialMediaList', () => ({
    useSocialMediaList: () => list,
}));

vi.mock('@/Modules/SocialMedia/hooks/useSocialMediaExport', () => ({
    useSocialMediaExport: () => exporter,
}));

vi.mock('@/Components/Forms/SelectField', () => ({
    default: ({
        label,
        name,
        value,
        onChange,
        options,
    }: {
        label: string;
        name: string;
        value: string | null;
        onChange: (value: string | null) => void;
        options: { label: string; value: string }[];
    }) => (
        <select
            aria-label={label}
            name={name}
            value={value ?? ''}
            onChange={(event) => onChange(event.target.value === '' ? null : event.target.value)}
        >
            <option value="">Any</option>
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </select>
    ),
}));

vi.mock('@/Components/DataTable', () => ({
    CrudDialog: ({
        open,
        title,
        children,
        confirmLabel,
        onConfirm,
    }: {
        open: boolean;
        title?: string;
        children?: ReactNode;
        confirmLabel?: string;
        onConfirm?: () => void;
    }) =>
        open ? (
            <div role="dialog">
                <h2>{title}</h2>
                {children}
                {confirmLabel ? (
                    <button type="button" onClick={onConfirm}>
                        {confirmLabel}
                    </button>
                ) : null}
            </div>
        ) : null,
}));

describe('SocialMedia Index', () => {
    beforeEach(() => {
        pageProps.canExport = true;
        pageProps.canView = true;
        vi.clearAllMocks();
    });

    afterEach(cleanup);

    it('renders the generated cover and the applied collection meta', () => {
        render(<SocialMediaIndex />);

        expect(screen.getByRole('img', { name: /Cover artwork for Storm season/ })).toBeTruthy();
        expect(screen.getByText('Scores passed')).toBeTruthy();
        expect(
            screen.getByRole('button', { name: 'Review Storm season roof inspection' }),
        ).toBeTruthy();
        expect(screen.getByRole('button', { name: 'CSV' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'XLSX' })).toBeTruthy();
    });

    it('pages through the URL controller and exports the applied filters', () => {
        render(<SocialMediaIndex />);

        fireEvent.click(screen.getByRole('button', { name: 'Next' }));
        expect(list.setPage).toHaveBeenCalledWith(2);

        fireEvent.click(screen.getByRole('button', { name: /Queue PDF/ }));
        expect(exporter.queue.mutate).toHaveBeenCalledWith(list.exportFilters);
    });

    it('submits the date range and rejects an inverted range', () => {
        render(<SocialMediaIndex />);

        fireEvent.change(screen.getByLabelText('Created from'), {
            target: { value: '2026-01-01' },
        });
        fireEvent.change(screen.getByLabelText('Created to'), {
            target: { value: '2026-01-31' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Filter' }));

        expect(list.applyFilters).toHaveBeenCalledWith({
            search: '',
            status: '',
            dateFrom: '2026-01-01',
            dateTo: '2026-01-31',
        });

        fireEvent.change(screen.getByLabelText('Created from'), {
            target: { value: '2026-02-01' },
        });
        fireEvent.change(screen.getByLabelText('Created to'), {
            target: { value: '2026-01-31' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Filter' }));

        expect(screen.getByText('The start date must be on or before the end date.')).toBeTruthy();
        expect(list.applyFilters).toHaveBeenCalledTimes(1);
    });

    it('hides the export toolbar without the export capability', () => {
        pageProps.canExport = false;

        render(<SocialMediaIndex />);

        expect(screen.queryByRole('button', { name: /Queue PDF/ })).toBeNull();
    });

    it('hides package review without the view capability', () => {
        pageProps.canView = false;

        render(<SocialMediaIndex />);

        expect(screen.queryByRole('button', { name: /Review Storm season/ })).toBeNull();
    });

    it('selects rows and confirms a bulk suspend with the selected uuids', () => {
        render(<SocialMediaIndex />);

        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Select Storm season roof inspection' }),
        );
        expect(screen.getByText('1 selected')).toBeTruthy();

        fireEvent.click(screen.getByRole('button', { name: 'Suspend selected' }));

        const dialog = screen.getByRole('dialog');
        fireEvent.click(within(dialog).getByRole('button', { name: 'Suspend selected' }));

        expect(router.post).toHaveBeenCalledWith(
            '/social-media/bulk-delete',
            { uuids: ['018f0000-0000-7000-8000-000000000001'] },
            expect.any(Object),
        );
    });
});

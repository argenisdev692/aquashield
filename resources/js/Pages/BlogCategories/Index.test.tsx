// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';

const { pageProps, router, table } = vi.hoisted(() => {
    const category: Modules.Blog.Data.BlogCategoryData = {
        uuid: '0192f0c0-0000-7000-8000-000000000001',
        blog_category_name: 'Water Mitigation',
        blog_category_slug: 'water-mitigation',
        blog_category_description: 'Drying and restoration',
        blog_category_image: null,
        image_url: null,
        status: 'active',
        posts_count: 0,
        created_by: 'Aqua Shield',
        created_at: '2026-11-29T10:00:00+00:00',
        updated_at: null,
        deleted_at: null,
    };

    return {
        pageProps: {
            categories: {
                data: [category],
                current_page: 2,
                last_page: 3,
                per_page: 25,
                from: 26,
                to: 50,
                total: 60,
            } as Modules.Blog.Data.BlogCategoryCollectionData,
            filters: {
                search: null,
                status: null,
                trashed: false,
                sort: '-created_at',
                page: 2,
                perPage: 25,
            } as Modules.Blog.Data.BlogCategoryFilterData,
            canCreate: true,
            canView: true,
            canUpdate: true,
            canDelete: true,
            canRestore: true,
            canBulkDelete: true,
            canBulkRestore: true,
            canExport: true,
            errors: {} as Record<string, string>,
        },
        router: {
            delete: vi.fn<(url: string, options: unknown) => void>(),
            post: vi.fn<(url: string, data: unknown, options: unknown) => void>(),
            patch: vi.fn<(url: string, data: unknown, options: unknown) => void>(),
            visit: vi.fn<(url: string) => void>(),
            reload: vi.fn<() => void>(),
        },
        table: {
            setPage: vi.fn<(page: number) => void>(),
            setPerPage: vi.fn<(perPage: number) => void>(),
            setSearch: vi.fn<(search: string) => void>(),
            setSort: vi.fn<(sort: unknown) => void>(),
            setFilters: vi.fn<(patch: unknown) => void>(),
            reset: vi.fn<() => void>(),
            exportUrl: vi.fn<(format: string) => string>(),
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
    usePage: () => ({ props: pageProps, url: '/blog-categories?page=2' }),
}));

vi.mock('@/Layouts/AppLayout', () => ({
    default: ({ children }: { children?: ReactNode }) => <main>{children}</main>,
}));

vi.mock('@/lib/visits', () => ({ useVisitPending: () => false }));

vi.mock('@/lib/crud-table', () => ({
    useCrudTable: () => ({
        kitProps: {
            page: 1,
            perPage: 15,
            search: '',
            sort: null,
            setPage: table.setPage,
            setPerPage: table.setPerPage,
            setSearch: table.setSearch,
            setSort: table.setSort,
        },
        state: { page: 2, perPage: 25, search: '', sort: null, filters: {} },
        activeFilterCount: 0,
        hasActiveFilters: false,
        error: null,
        setFilters: table.setFilters,
        reset: table.reset,
        exportUrl: table.exportUrl,
    }),
}));

vi.mock('@/Components/DataTable', () => ({
    DataTableKit: ({
        data,
        page,
        perPage,
        rowActions,
        actions,
        actionError,
        onBulkDelete,
        onBulkRestore,
    }: {
        data: Modules.Blog.Data.BlogCategoryData[];
        page: number;
        perPage: number;
        rowActions: (row: Modules.Blog.Data.BlogCategoryData) => ReactNode;
        actions?: ReactNode;
        actionError?: string | null;
        onBulkDelete?: (rows: Modules.Blog.Data.BlogCategoryData[]) => void;
        onBulkRestore?: (rows: Modules.Blog.Data.BlogCategoryData[]) => void;
    }) => (
        <div data-page={page} data-per-page={perPage}>
            {actions}
            {actionError ? <p role="alert">{actionError}</p> : null}
            {data.map((row) => (
                <div key={row.uuid}>
                    <span>{row.blog_category_name}</span>
                    {rowActions(row)}
                </div>
            ))}
            {onBulkDelete ? (
                <button type="button" onClick={() => onBulkDelete(data)}>
                    Bulk delete
                </button>
            ) : null}
            {onBulkRestore ? (
                <button type="button" onClick={() => onBulkRestore(data)}>
                    Bulk restore
                </button>
            ) : null}
        </div>
    ),
    CrudFilters: () => null,
    DataTableRowActions: ({
        actions,
    }: {
        actions: { label: string; href?: string; onClick?: () => void }[];
    }) => (
        <div>
            {actions.map((action) =>
                action.href ? (
                    <a key={action.label} href={action.href}>
                        {action.label}
                    </a>
                ) : (
                    <button key={action.label} type="button" onClick={action.onClick}>
                        {action.label}
                    </button>
                ),
            )}
        </div>
    ),
    CrudDialog: ({
        open,
        title,
        confirmLabel,
        onConfirm,
        error,
    }: {
        open: boolean;
        title: string;
        confirmLabel: string;
        onConfirm: () => void;
        error?: string | null;
    }) =>
        open ? (
            <div role="dialog">
                <h2>{title}</h2>
                {error ? <p role="alert">{error}</p> : null}
                <button type="button" onClick={onConfirm}>
                    {confirmLabel}
                </button>
            </div>
        ) : null,
}));

import BlogCategoriesIndex from './Index';

beforeEach(() => {
    pageProps.categories = {
        data: [
            {
                uuid: '0192f0c0-0000-7000-8000-000000000001',
                blog_category_name: 'Water Mitigation',
                blog_category_slug: 'water-mitigation',
                blog_category_description: 'Drying and restoration',
                blog_category_image: null,
                image_url: null,
                status: 'active',
                posts_count: 0,
                created_by: 'Aqua Shield',
                created_at: '2026-11-29T10:00:00+00:00',
                updated_at: null,
                deleted_at: null,
            },
        ],
        current_page: 2,
        last_page: 3,
        per_page: 25,
        from: 26,
        to: 50,
        total: 60,
    };
    pageProps.canCreate = true;
    pageProps.canDelete = true;
    pageProps.canRestore = true;
    pageProps.canBulkDelete = true;
    pageProps.canBulkRestore = true;
    pageProps.errors = {};
    router.delete.mockClear();
    router.post.mockClear();
    router.patch.mockClear();
});

afterEach(cleanup);

describe('BlogCategories/Index', () => {
    it('renders server rows and the server-clamped pagination', () => {
        render(<BlogCategoriesIndex />);

        expect(screen.getByText('Water Mitigation')).toBeTruthy();
        expect(screen.getByText('Add category').closest('a')?.getAttribute('href')).toBe(
            '/blog-categories/create',
        );
        const table = screen.getByText('Water Mitigation').closest('[data-page]');
        expect(table?.getAttribute('data-page')).toBe('2');
        expect(table?.getAttribute('data-per-page')).toBe('25');
    });

    it('confirms a single delete before sending the Inertia request', () => {
        render(<BlogCategoriesIndex />);

        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
        expect(router.delete).not.toHaveBeenCalled();
        fireEvent.click(screen.getByRole('button', { name: 'Delete category' }));

        expect(router.delete).toHaveBeenCalledWith(
            '/blog-categories/0192f0c0-0000-7000-8000-000000000001',
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('offers restore for a soft-deleted row', () => {
        pageProps.categories.data[0] = {
            ...pageProps.categories.data[0],
            deleted_at: '2026-11-29T11:00:00Z',
        };
        render(<BlogCategoriesIndex />);

        fireEvent.click(screen.getByRole('button', { name: 'Restore' }));

        expect(router.patch).toHaveBeenCalledWith(
            '/blog-categories/0192f0c0-0000-7000-8000-000000000001/restore',
            {},
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('sends UUIDs for both bulk lifecycle actions', () => {
        render(<BlogCategoriesIndex />);

        fireEvent.click(screen.getByRole('button', { name: 'Bulk delete' }));
        fireEvent.click(screen.getByRole('button', { name: 'Bulk restore' }));

        expect(router.post).toHaveBeenNthCalledWith(
            1,
            '/blog-categories/bulk-delete',
            { uuids: ['0192f0c0-0000-7000-8000-000000000001'] },
            expect.objectContaining({ preserveScroll: true }),
        );
        expect(router.post).toHaveBeenNthCalledWith(
            2,
            '/blog-categories/bulk-restore',
            { uuids: ['0192f0c0-0000-7000-8000-000000000001'] },
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('hides the create action without the server capability', () => {
        pageProps.canCreate = false;
        render(<BlogCategoriesIndex />);

        expect(screen.queryByText('Add category')).toBeNull();
    });

    it('surfaces a malformed table URL error from the shared validation bag', () => {
        pageProps.errors = { filter: 'Unknown filter [foo].' };
        render(<BlogCategoriesIndex />);

        expect(screen.getByRole('alert').textContent).toContain('Unknown filter [foo].');
    });

    it('surfaces a rejected bulk action in the page alert', () => {
        render(<BlogCategoriesIndex />);
        fireEvent.click(screen.getByRole('button', { name: 'Bulk delete' }));
        const options = router.post.mock.calls[0]?.[2] as {
            onHttpException?: (response: { status: number }) => boolean | void;
        };

        act(() => {
            expect(options.onHttpException?.({ status: 403 })).toBe(false);
        });

        expect(screen.getByRole('alert').textContent).toContain('permission');
    });
});

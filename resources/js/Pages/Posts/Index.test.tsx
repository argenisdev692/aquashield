// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';

const { pageProps, router } = vi.hoisted(() => ({
    pageProps: {
        posts: {
            data: [],
            meta: { current_page: 2, per_page: 25, total: 60, last_page: 3 },
        } as Modules.Post.Application.DTOs.PostCollectionData,
        filters: {
            category_uuid: null,
            trashed: false,
            sort_field: 'created_at',
            sort_order: -1,
            search: null,
            status: null,
            date_from: null,
            date_to: null,
        } as Modules.Post.Application.DTOs.PostFilterData,
        categoryOptions: [] as Modules.Post.Application.DTOs.PostCategoryData[],
        canCreate: true,
        canView: true,
        canUpdate: true,
        canDelete: true,
        canRestore: true,
        canBulkDelete: true,
        canBulkRestore: true,
        errors: {} as Record<string, string>,
    },
    router: {
        delete: vi.fn<(url: string, options: unknown) => void>(),
        post: vi.fn<(url: string, data: unknown, options: unknown) => void>(),
        patch: vi.fn<(url: string, data: unknown, options: unknown) => void>(),
        visit: vi.fn<(url: string) => void>(),
        reload: vi.fn<() => void>(),
    },
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href, ...props }: ComponentProps<'a'>) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router,
    usePage: () => ({ props: pageProps, url: '/posts?page=2' }),
}));
vi.mock('@/Layouts/AppLayout', () => ({
    default: ({
        title,
        actions,
        children,
    }: {
        title: string;
        actions?: ReactNode;
        children?: ReactNode;
    }) => (
        <main>
            <h1>{title}</h1>
            {actions}
            {children}
        </main>
    ),
}));
vi.mock('@/lib/visits', () => ({ useVisitPending: () => false }));
vi.mock('@/lib/crud-table', () => ({
    useCrudTable: () => ({
        kitProps: {
            page: 1,
            perPage: 15,
            search: '',
            sort: null,
            setPage: vi.fn<(page: number) => void>(),
            setPerPage: vi.fn<(perPage: number) => void>(),
            setSearch: vi.fn<(search: string) => void>(),
            setSort: vi.fn<(sort: unknown) => void>(),
        },
        state: { page: 2, perPage: 25, search: '', sort: null, filters: {} },
        activeFilterCount: 0,
        hasActiveFilters: false,
        error: null,
        setFilters: vi.fn<(patch: unknown) => void>(),
        reset: vi.fn<() => void>(),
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
        data: Modules.Post.Application.DTOs.PostListData[];
        page: number;
        perPage: number;
        rowActions?: (row: Modules.Post.Application.DTOs.PostListData) => ReactNode;
        actions?: ReactNode;
        actionError?: string | null;
        onBulkDelete?: (rows: Modules.Post.Application.DTOs.PostListData[]) => void;
        onBulkRestore?: (rows: Modules.Post.Application.DTOs.PostListData[]) => void;
    }) => (
        <div
            data-page={page}
            data-per-page={perPage}
            data-row-actions={rowActions ? 'present' : 'absent'}
        >
            {actions}
            {actionError ? <p role="alert">{actionError}</p> : null}
            {data.map((row) => (
                <div key={row.uuid}>
                    <span>{row.title}</span>
                    {rowActions ? rowActions(row) : null}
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
        loading,
        error,
    }: {
        open: boolean;
        title: string;
        confirmLabel: string;
        onConfirm: () => void;
        loading?: boolean;
        error?: string | null;
    }) =>
        open ? (
            <div role="dialog">
                <h2>{title}</h2>
                {error ? <p role="alert">{error}</p> : null}
                <button type="button" onClick={onConfirm} disabled={loading}>
                    {confirmLabel}
                </button>
            </div>
        ) : null,
}));

import PostsIndex from './Index';

const category: Modules.Post.Application.DTOs.PostCategoryData = {
    uuid: '0192f0c0-0000-7000-8000-000000000001',
    name: 'Water Mitigation',
    slug: 'water-mitigation',
};

const post: Modules.Post.Application.DTOs.PostListData = {
    uuid: '0192f0c0-0000-7000-8000-000000000002',
    title: 'Water damage documentation',
    slug: 'water-damage-documentation',
    excerpt: 'A practical guide.',
    cover_image_url: null,
    meta_title: null,
    meta_description: null,
    meta_keywords: null,
    category,
    author_uuid: null,
    author_name: 'Admin',
    status: 'draft',
    scheduled_at: null,
    published_at: null,
    is_ai_generated: false,
    ai_provider: null,
    seo_score: null,
    eeat_score: null,
    human_writing_index: null,
    ai_detection_risk: null,
    is_deleted: false,
};

beforeEach(() => {
    pageProps.posts = {
        data: [post],
        meta: { current_page: 2, per_page: 25, total: 60, last_page: 3 },
    };
    pageProps.categoryOptions = [category];
    pageProps.canCreate = true;
    pageProps.canView = true;
    pageProps.canUpdate = true;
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

describe('Posts/Index', () => {
    it('renders server rows and server-clamped pagination', () => {
        render(<PostsIndex />);

        expect(screen.getByText(post.title)).toBeTruthy();
        expect(screen.getByText('New post').closest('a')?.getAttribute('href')).toBe(
            '/posts/create',
        );
        const table = screen.getByText(post.title).closest('[data-page]');
        expect(table?.getAttribute('data-page')).toBe('2');
        expect(table?.getAttribute('data-per-page')).toBe('25');
        expect(screen.queryByRole('button', { name: 'Restore' })).toBeNull();
    });

    it('confirms a single delete before sending the Inertia request', () => {
        render(<PostsIndex />);

        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
        expect(router.delete).not.toHaveBeenCalled();
        fireEvent.click(screen.getByRole('button', { name: 'Delete post' }));

        expect(router.delete).toHaveBeenCalledWith(
            `/posts/${post.uuid}`,
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('offers restore for a soft-deleted row', () => {
        pageProps.posts.data[0] = { ...post, is_deleted: true };
        render(<PostsIndex />);

        expect(screen.queryByRole('link', { name: 'Edit' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Delete' })).toBeNull();
        const restore = screen.getByRole('button', { name: 'Restore' });
        fireEvent.click(restore);
        fireEvent.click(restore);

        expect(router.patch).toHaveBeenCalledTimes(1);
        expect(router.patch).toHaveBeenCalledWith(
            `/posts/${post.uuid}/restore`,
            {},
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('sends UUIDs for both bulk lifecycle actions', () => {
        render(<PostsIndex />);

        fireEvent.click(screen.getByRole('button', { name: 'Bulk delete' }));
        fireEvent.click(screen.getByRole('button', { name: 'Bulk restore' }));

        expect(router.post).toHaveBeenNthCalledWith(
            1,
            '/posts/bulk-delete',
            { uuids: [post.uuid] },
            expect.objectContaining({ preserveScroll: true }),
        );
        expect(router.post).toHaveBeenNthCalledWith(
            2,
            '/posts/bulk-restore',
            { uuids: [post.uuid] },
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('hides the create action without the server capability', () => {
        pageProps.canCreate = false;
        render(<PostsIndex />);

        expect(screen.queryByText('New post')).toBeNull();
    });

    it('hides row and bulk actions without their server capabilities', () => {
        pageProps.canView = false;
        pageProps.canUpdate = false;
        pageProps.canDelete = false;
        pageProps.canRestore = false;
        pageProps.canBulkDelete = false;
        pageProps.canBulkRestore = false;
        render(<PostsIndex />);

        expect(screen.queryByRole('link', { name: 'Preview' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Edit' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Delete' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Restore' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Bulk delete' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Bulk restore' })).toBeNull();
        // No capability means no actions column at all, not an empty one.
        expect(
            screen.getByText(post.title).closest('[data-page]')?.getAttribute('data-row-actions'),
        ).toBe('absent');
    });

    it('keeps the delete dialog open on failure and blocks duplicate confirmation', () => {
        render(<PostsIndex />);

        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
        fireEvent.click(screen.getByRole('button', { name: 'Delete post' }));
        fireEvent.click(screen.getByRole('button', { name: 'Delete post' }));

        expect(router.delete).toHaveBeenCalledTimes(1);
        const options = router.delete.mock.calls[0]?.[1] as {
            onHttpException?: (response: { status: number }) => boolean | void;
            onFinish?: () => void;
        };
        act(() => {
            expect(options.onHttpException?.({ status: 403 })).toBe(false);
        });
        expect(screen.getByRole('dialog')).toBeTruthy();
        expect(screen.getByRole('alert').textContent).toContain('permission');

        act(() => options.onFinish?.());
        expect(
            (screen.getByRole('button', { name: 'Delete post' }) as HTMLButtonElement).disabled,
        ).toBe(false);
    });

    it('surfaces a malformed table URL error', () => {
        pageProps.errors = { status: 'Choose a valid status.' };
        render(<PostsIndex />);

        expect(screen.getByRole('alert').textContent).toContain('Choose a valid status.');
    });

    it('surfaces a rejected bulk action in the page alert', () => {
        render(<PostsIndex />);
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

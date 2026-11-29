// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';

const { pageProps, router } = vi.hoisted(() => ({
    pageProps: {
        category: {
            data: {
                uuid: '0192f0c0-0000-7000-8000-000000000001',
                blog_category_name: 'Water Mitigation',
                blog_category_slug: 'water-mitigation',
                blog_category_description: 'Drying and restoration',
                blog_category_image: null,
                image_url: null,
                status: 'active',
                posts_count: 3,
                created_by: 'Aqua Shield',
                created_at: '2026-11-29T10:00:00+00:00',
                updated_at: null,
                deleted_at: null,
            },
        } as Modules.Blog.Data.BlogCategoryDetailData,
        canUpdate: true,
        canDelete: true,
        canRestore: false,
    },
    router: {
        delete: vi.fn<(url: string, options: unknown) => void>(),
        patch: vi.fn<(url: string, data: unknown, options: unknown) => void>(),
        visit: vi.fn<(url: string) => void>(),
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
}));

vi.mock('@/Layouts/AppLayout', () => ({
    default: ({ children, actions }: { children?: ReactNode; actions?: ReactNode }) => (
        <main>
            {actions}
            {children}
        </main>
    ),
}));

vi.mock('@/Components/DataTable', () => ({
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

import BlogCategoriesShow from './Show';

beforeEach(() => {
    pageProps.category.data.deleted_at = null;
    pageProps.canUpdate = true;
    pageProps.canDelete = true;
    pageProps.canRestore = false;
    router.delete.mockClear();
    router.patch.mockClear();
});

afterEach(cleanup);

describe('BlogCategories/Show', () => {
    it('renders the generated category contract and edit link', () => {
        render(<BlogCategoriesShow {...pageProps} />);

        expect(screen.getByText('Water Mitigation')).toBeTruthy();
        expect(screen.getByText('water-mitigation')).toBeTruthy();
        // The detail list exposes the posts relationship the schema owns.
        expect(screen.getByText('Posts').nextElementSibling?.textContent).toBe('3');
        expect(screen.getByText('Edit').closest('a')?.getAttribute('href')).toBe(
            '/blog-categories/0192f0c0-0000-7000-8000-000000000001/edit',
        );
    });

    it('requires dialog confirmation before deleting', () => {
        render(<BlogCategoriesShow {...pageProps} />);

        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
        expect(router.delete).not.toHaveBeenCalled();
        fireEvent.click(
            within(screen.getByRole('dialog')).getByRole('button', { name: 'Delete category' }),
        );

        expect(router.delete).toHaveBeenCalledWith(
            '/blog-categories/0192f0c0-0000-7000-8000-000000000001',
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('keeps the confirmation open and explains a rejected delete', () => {
        render(<BlogCategoriesShow {...pageProps} />);
        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
        fireEvent.click(
            within(screen.getByRole('dialog')).getByRole('button', { name: 'Delete category' }),
        );
        const options = router.delete.mock.calls[0]?.[1] as {
            onHttpException?: (response: { status: number }) => boolean | void;
        };

        act(() => {
            expect(options.onHttpException?.({ status: 403 })).toBe(false);
        });

        const dialog = screen.getByRole('dialog');
        expect(within(dialog).getByRole('alert').textContent).toContain('permission');
    });

    it('restores a deleted category and hides edit/delete actions', () => {
        pageProps.category.data.deleted_at = '2026-11-29T11:00:00+00:00';
        pageProps.canUpdate = false;
        pageProps.canDelete = false;
        pageProps.canRestore = true;
        render(<BlogCategoriesShow {...pageProps} />);

        expect(screen.queryByText('Edit')).toBeNull();
        expect(screen.queryByRole('button', { name: 'Delete' })).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Restore' }));

        expect(router.patch).toHaveBeenCalledWith(
            '/blog-categories/0192f0c0-0000-7000-8000-000000000001/restore',
            {},
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('locks the restore action while the request is in flight', () => {
        pageProps.category.data.deleted_at = '2026-11-29T11:00:00+00:00';
        pageProps.canUpdate = false;
        pageProps.canDelete = false;
        pageProps.canRestore = true;
        render(<BlogCategoriesShow {...pageProps} />);

        fireEvent.click(screen.getByRole('button', { name: 'Restore' }));

        const pending = screen.getByRole('button', { name: /Restoring/ });
        expect(pending).toHaveProperty('disabled', true);
        expect(router.patch).toHaveBeenCalledTimes(1);

        fireEvent.click(pending);
        expect(router.patch).toHaveBeenCalledTimes(1);
    });
});

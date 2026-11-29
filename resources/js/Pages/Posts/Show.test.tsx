// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';

const { router } = vi.hoisted(() => ({
    router: {
        delete: vi.fn<(url: string, options: unknown) => void>(),
        patch: vi.fn<(url: string, data: unknown, options: unknown) => void>(),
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
vi.mock('@/Components/DataTable', () => ({
    CrudDialog: ({
        open,
        title,
        confirmLabel,
        onConfirm,
    }: {
        open: boolean;
        title: string;
        confirmLabel: string;
        onConfirm: () => void;
    }) =>
        open ? (
            <div role="dialog">
                <h2>{title}</h2>
                <button type="button" onClick={onConfirm}>
                    {confirmLabel}
                </button>
            </div>
        ) : null,
}));
import PostsShow from './Show';

const category: Modules.Post.Application.DTOs.PostCategoryData = {
    uuid: '0192f0c0-0000-7000-8000-000000000001',
    name: 'Water Mitigation',
    slug: 'water-mitigation',
};

const post: Modules.Post.Application.DTOs.PostData = {
    uuid: '0192f0c0-0000-7000-8000-000000000002',
    title: 'Water damage documentation',
    slug: 'water-damage-documentation',
    content: '<p>Body</p>',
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
    router.delete.mockClear();
    router.patch.mockClear();
});

afterEach(cleanup);

describe('Posts/Show', () => {
    it('closes the delete confirmation after a successful soft delete', () => {
        render(
            <PostsShow
                post={{ data: post }}
                canUpdate={false}
                canDelete
                canRestore={false}
                returnTo="/posts"
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
        fireEvent.click(screen.getByRole('button', { name: 'Delete post' }));

        const options = router.delete.mock.calls[0]?.[1] as { onSuccess?: () => void };
        act(() => options.onSuccess?.());

        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('prevents duplicate restore submissions and shows pending state', () => {
        render(
            <PostsShow
                post={{ data: { ...post, is_deleted: true } }}
                canUpdate={false}
                canDelete={false}
                canRestore
                returnTo="/posts"
            />,
        );
        const restore = screen.getByRole('button', { name: 'Restore post' });

        fireEvent.click(restore);
        fireEvent.click(restore);

        expect(router.patch).toHaveBeenCalledTimes(1);
        expect((restore as HTMLButtonElement).disabled).toBe(true);
        expect(restore.textContent).toContain('Restoring');

        const options = router.patch.mock.calls[0]?.[2] as { onFinish?: () => void };
        act(() => options.onFinish?.());
    });
});

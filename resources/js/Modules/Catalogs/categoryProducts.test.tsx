// @vitest-environment jsdom
/**
 * Product categories: the shared catalogue screens, plus what only this one
 * does — the server can refuse a delete, and a category links to its products.
 */
import type { ReactNode } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';

type VisitOptions = {
    onError?: (errors: Record<string, string>) => void;
    onFinish?: () => void;
};

const { destroy, post, page } = vi.hoisted(() => ({
    destroy: vi.fn<(url: string, options: VisitOptions) => void>(),
    post: vi.fn<(url: string, data: unknown, options: VisitOptions) => void>(),
    page: {
        url: '/category-products',
        props: { errors: {} as Record<string, string>, authPermissions: [] as string[] },
    },
}));

vi.mock('@/lib/http', () => ({ requestJson: vi.fn<() => Promise<unknown>>() }));

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        Link: ({ children, href, ...props }: { children?: ReactNode; href: string }) => (
            <a href={href} {...props}>
                {children}
            </a>
        ),
        usePage: () => page,
        router: {
            delete: destroy,
            patch: vi.fn<() => void>(),
            post,
            visit: vi.fn<() => void>(),
            reload: vi.fn<() => void>(),
            on: () => () => undefined,
        },
        useForm: <T extends Record<string, string>>(initial: T) => {
            const [data, setData] = useState(initial);

            return {
                data,
                setData: (update: (previous: T) => T) => setData(update),
                errors: {},
                clearErrors: () => undefined,
                processing: false,
                isDirty: false,
                post: vi.fn<() => void>(),
                put: vi.fn<() => void>(),
            };
        },
    };
});

vi.mock('@/Layouts/AppLayout', () => ({
    default: ({ title, children }: { title: string; children: ReactNode }) => (
        <main>
            <h1>{title}</h1>
            {children}
        </main>
    ),
}));

import CategoryProductsCreate from '@/pages/CategoryProducts/Create';
import CategoryProductsEdit from '@/pages/CategoryProducts/Edit';
import CategoryProductsIndex from '@/pages/CategoryProducts/Index';
import CategoryProductsShow from '@/pages/CategoryProducts/Show';
import { CATEGORY_PRODUCTS } from './definitions';
import { catalogForm, catalogSchema } from './schemas/catalog';

const category: Modules.Products.Data.CategoryProductData = {
    uuid: '0192f0c0-0000-7000-8000-000000000003',
    category_product_name: 'Equipment',
    created_at: '2026-12-01T10:00:00+00:00',
    updated_at: '2026-12-01T10:00:00+00:00',
    deleted_at: null,
};

const deleted = { ...category, deleted_at: '2026-12-02T10:00:00+00:00' };

const REFUSAL = 'Move or delete the products first. Still in use: Equipment (120).';

const index = () => (
    <CategoryProductsIndex
        categoryProducts={{ data: [category], current_page: 1, per_page: 15, total: 1 }}
        filters={{
            search: null,
            trashed: false,
            sort: 'category_product_name',
            page: 1,
            perPage: 15,
        }}
        canCreate
        canView
        canUpdate
        canDelete
        canRestore
        canBulkDelete
        canBulkRestore
    />
);

const show = (record: Modules.Products.Data.CategoryProductData) => (
    <CategoryProductsShow
        categoryProduct={{ data: record }}
        canUpdate={record.deleted_at === null}
        canDelete={record.deleted_at === null}
        canRestore={record.deleted_at !== null}
    />
);

const renderForm = (form: ReactNode) =>
    render(<QueryClientProvider client={new QueryClient()}>{form}</QueryClientProvider>);

/** Confirms the open dialog, then answers the way the server refuses it. */
const confirmAndRefuse = async (): Promise<HTMLElement> => {
    const dialog = await screen.findByRole('dialog');

    expect(dialog.textContent).toContain('still has products cannot be deleted');
    fireEvent.click(
        Array.from(dialog.querySelectorAll('button')).find(
            (button) => button.textContent === 'Delete',
        ) as HTMLButtonElement,
    );
    act(() => {
        destroy.mock.calls[0]?.[1].onError?.({ uuids: REFUSAL });
        destroy.mock.calls[0]?.[1].onFinish?.();
    });

    return dialog;
};

afterEach(() => {
    cleanup();
});

beforeEach(() => {
    vi.clearAllMocks();
    page.props.errors = {};
    page.props.authPermissions = [];
});

describe('product category schema', () => {
    it('needs a name of at most 255 characters and nothing else', () => {
        const accepts = (name: string): boolean =>
            catalogSchema(CATEGORY_PRODUCTS).safeParse({
                ...catalogForm(CATEGORY_PRODUCTS),
                category_product_name: name,
            }).success;

        expect(Object.keys(catalogForm(CATEGORY_PRODUCTS))).toEqual(['category_product_name']);
        expect([accepts('PPE'), accepts('   '), accepts('x'.repeat(256))]).toEqual([
            true,
            false,
            false,
        ]);
    });
});

describe('CategoryProductsIndex', () => {
    it('describes the price list and has no structural accessibility violations', async () => {
        const { container } = render(index());

        expect(container.textContent).toContain('Groups the price list');
        expect(container.textContent).not.toContain('when a claim is taken');
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('keeps the dialog open and announces why a category cannot be deleted', async () => {
        render(index());
        fireEvent.click(screen.getByRole('button', { name: 'Actions for Equipment' }));
        fireEvent.click(await screen.findByRole('menuitem', { name: 'Delete' }));

        const dialog = await confirmAndRefuse();

        expect(dialog.querySelector('[role="alert"]')?.textContent).toContain(REFUSAL);
        expect(screen.getByRole('dialog')).toBe(dialog);
    });

    it('sends a bulk delete once and shows why the server refused all of it', async () => {
        render(index());
        fireEvent.click(screen.getByRole('checkbox', { name: 'Select all rows on this page' }));
        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));

        const dialog = await screen.findByRole('dialog');
        expect(dialog.textContent).toContain('still has products cannot be deleted');
        fireEvent.click(
            Array.from(dialog.querySelectorAll('button')).find((button) =>
                button.textContent?.startsWith('Delete'),
            ) as HTMLButtonElement,
        );

        expect(post.mock.calls.map(([url, data]) => [url, data])).toEqual([
            ['/category-products/bulk-delete', { uuids: [category.uuid] }],
        ]);

        act(() => {
            post.mock.calls[0]?.[2].onError?.({ uuids: REFUSAL });
            post.mock.calls[0]?.[2].onFinish?.();
        });

        expect(screen.getByText(REFUSAL).closest('[role="alert"]')).not.toBeNull();
    });
});

describe('CategoryProductsShow', () => {
    it('has no structural accessibility violations', async () => {
        const { container } = render(show(category));

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('links to the products of the category only for someone who may list them', () => {
        render(show(category));
        expect(screen.queryByRole('link', { name: 'View products' })).toBeNull();
        cleanup();

        page.props.authPermissions = ['VIEW_ANY_PRODUCT'];
        render(show(category));
        expect(screen.getByRole('link', { name: 'View products' }).getAttribute('href')).toBe(
            `/products?filter%5Bcategory%5D=${category.uuid}`,
        );
        cleanup();

        render(show(deleted));
        expect(screen.queryByRole('link', { name: 'View products' })).toBeNull();
    });

    it('explains a refused delete in place', async () => {
        render(show(category));
        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));

        const dialog = await confirmAndRefuse();

        expect(dialog.querySelector('[role="alert"]')?.textContent).toContain(REFUSAL);
    });
});

describe('product category forms', () => {
    it('Create has no structural accessibility violations', async () => {
        const { container } = renderForm(<CategoryProductsCreate />);

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('Edit loads the name and has no structural accessibility violations', async () => {
        const { container } = renderForm(
            <CategoryProductsEdit categoryProduct={{ data: category }} />,
        );

        expect(
            (screen.getByRole('textbox', { name: /^Category name/ }) as HTMLInputElement).value,
        ).toBe('Equipment');
        expect(await a11yViolations(container)).toEqual([]);
    });
});

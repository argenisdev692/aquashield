// @vitest-environment jsdom
import type { ReactNode } from 'react';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';

type VisitOptions = {
    onSuccess?: () => void;
    onCancel?: () => void;
    onFinish?: () => void;
    onHttpException?: (response: { status: number }) => void;
};

type Write = (url: string, data: unknown, options: VisitOptions) => void;

const { destroy, patch, post, formPost, formPut, formStore, page } = vi.hoisted(() => {
    // The server's side of a form. A subscribable store, so a change re-renders
    // the way Inertia's own state does, even through memoised parents.
    let state = { processing: false, errors: {} as Record<string, string> };
    const listeners = new Set<() => void>();

    return {
        destroy: vi.fn<(url: string, options: VisitOptions) => void>(),
        patch: vi.fn<Write>(),
        post: vi.fn<Write>(),
        formPost: vi.fn<(url: string, options: VisitOptions) => void>(),
        formPut: vi.fn<(url: string, options: VisitOptions) => void>(),
        formStore: {
            get: () => state,
            set: (patch: Partial<typeof state>) => {
                state = { ...state, ...patch };
                listeners.forEach((listener) => listener());
            },
            subscribe: (listener: () => void) => {
                listeners.add(listener);

                return () => void listeners.delete(listener);
            },
        },
        page: { url: '/products', props: { errors: {} as Record<string, string> } },
    };
});

vi.mock('@inertiajs/react', async () => {
    const { useState, useSyncExternalStore } = await import('react');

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
            patch,
            post,
            visit: vi.fn<() => void>(),
            reload: vi.fn<() => void>(),
            on: () => () => undefined,
        },
        useForm: <T extends Record<string, string>>(initial: T) => {
            const [data, setData] = useState(initial);
            const server = useSyncExternalStore(formStore.subscribe, formStore.get);

            return {
                data,
                setData: (update: (previous: T) => T) => setData(update),
                errors: server.errors,
                clearErrors: () => undefined,
                processing: server.processing,
                isDirty: JSON.stringify(data) !== JSON.stringify(initial),
                post: formPost,
                put: formPut,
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

import ProductsCreate from '@/pages/Products/Create';
import ProductsEdit from '@/pages/Products/Edit';
import ProductsIndex from '@/pages/Products/Index';
import ProductsShow from '@/pages/Products/Show';
import { INTERRUPTED_COPY } from '@/lib/inertia-errors';
import Price from './components/Price';
import { productForm, productSchema } from './schemas/product';

const categories = [{ value: '0192f0c0-0000-7000-8000-0000000000c1', label: 'Equipment' }];

const product: Modules.Products.Data.ProductData = {
    uuid: '0192f0c0-0000-7000-8000-000000000001',
    product_name: 'Air mover',
    product_description: null,
    price: '1190.50',
    unit: 'EA',
    order_position: null,
    category_uuid: '0192f0c0-0000-7000-8000-0000000000c1',
    category_name: 'Equipment',
    created_at: '2026-12-01T10:00:00+00:00',
    updated_at: '2026-12-01T10:00:00+00:00',
    deleted_at: null,
};

const deleted = { ...product, deleted_at: '2026-12-02T10:00:00+00:00' };

const index = (rows: Modules.Products.Data.ProductData[] = [product]) => (
    <ProductsIndex
        products={{ data: rows, current_page: 1, per_page: 15, total: rows.length }}
        filters={{
            category: null,
            search: null,
            trashed: false,
            sort: 'product_name',
            page: 1,
            perPage: 15,
        }}
        categories={categories}
        canCreate
        canView
        canUpdate
        canDelete
        canRestore
        canBulkDelete
        canBulkRestore
    />
);

const openRowAction = async (name: string): Promise<void> => {
    fireEvent.click(screen.getByRole('button', { name: 'Actions for Air mover' }));
    fireEvent.click(await screen.findByRole('menuitem', { name }));
};

const confirmDelete = async (): Promise<void> => {
    const dialog = await screen.findByRole('dialog');
    const confirm = Array.from(dialog.querySelectorAll('button')).find(
        (button) => button.textContent === 'Delete',
    );
    fireEvent.click(confirm as HTMLButtonElement);
};

afterEach(() => {
    cleanup();
});

beforeEach(() => {
    vi.clearAllMocks();
    formStore.set({ processing: false, errors: {} });
    page.props.errors = {};
});

describe('product schema', () => {
    const valid = { ...productForm(categories, product) };

    it('keeps the price a string within the column bounds', () => {
        for (const price of ['', '0', '190', '190.5', '.75', '99999999.99']) {
            expect([price, productSchema.safeParse({ ...valid, price }).success]).toEqual([
                price,
                true,
            ]);
        }

        for (const price of ['-1', '1,200', '1.005', '100000000', '1e3', '$5']) {
            expect([price, productSchema.safeParse({ ...valid, price }).success]).toEqual([
                price,
                false,
            ]);
        }
    });

    it('starts without a category that is no longer offered', () => {
        expect(productForm([], product).category_uuid).toBe('');
        expect(productForm(categories, product).price).toBe('1190.50');
    });
});

describe('Price', () => {
    it('formats dollars and says in words when there is none', () => {
        const { container, rerender } = render(<Price value="1190.50" />);
        expect(container.textContent).toBe('$1,190.50');

        rerender(<Price value={null} />);
        expect(screen.getByText('Not set')).toBeTruthy();
    });
});

describe('ProductsIndex', () => {
    it('has no structural accessibility violations and announces the result count', async () => {
        const { container } = render(index());

        expect(container.textContent).toContain('1 product matches the current view.');
        expect(screen.getByRole('link', { name: 'Air mover' }).getAttribute('href')).toBe(
            `/products/${product.uuid}`,
        );
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('deletes only after confirming, then moves focus to the result summary', async () => {
        const view = render(index());
        await openRowAction('Delete');
        expect(destroy).not.toHaveBeenCalled();

        await confirmDelete();
        expect(destroy).toHaveBeenCalledTimes(1);
        expect(destroy.mock.calls[0]?.[0]).toBe(`/products/${product.uuid}`);

        act(() => {
            view.rerender(index([]));
            destroy.mock.calls[0]?.[1].onSuccess?.();
            destroy.mock.calls[0]?.[1].onFinish?.();
        });

        await waitFor(() => expect(document.activeElement?.getAttribute('role')).toBe('status'));
        expect(document.activeElement?.textContent).toContain('0 products match');
    });

    it('says so when another visit interrupts a restore', async () => {
        render(index([deleted]));
        await openRowAction('Restore');

        act(() => {
            patch.mock.calls[0]?.[2].onCancel?.();
            patch.mock.calls[0]?.[2].onFinish?.();
        });

        expect(screen.getByText(INTERRUPTED_COPY)).toBeTruthy();
    });

    it('does not start a second write while one is in flight', async () => {
        render(index([deleted]));
        await openRowAction('Restore');
        await openRowAction('Restore');

        expect(patch).toHaveBeenCalledTimes(1);
    });

    it('shows a refused category filter instead of passing off stale rows', () => {
        page.props.errors = { category: 'The category field must be a valid UUID.' };
        render(index());

        expect(screen.getByRole('alert').textContent).toContain('valid UUID');
    });
});

describe('ProductsShow', () => {
    const show = (record: Modules.Products.Data.ProductData) => (
        <ProductsShow
            product={{ data: record }}
            canUpdate={record.deleted_at === null}
            canDelete={record.deleted_at === null}
            canRestore={record.deleted_at !== null}
        />
    );

    it('has no structural accessibility violations', async () => {
        const { container } = render(show(product));

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('keeps focus on the record once Delete is replaced by Restore', async () => {
        const view = render(show(product));
        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
        await confirmDelete();

        act(() => {
            view.rerender(show(deleted));
            destroy.mock.calls[0]?.[1].onSuccess?.();
            destroy.mock.calls[0]?.[1].onFinish?.();
        });

        await waitFor(() => expect(document.activeElement?.tagName).toBe('SECTION'));
        expect(screen.getByRole('button', { name: 'Restore' })).toBeTruthy();
    });
});

describe('product form pages', () => {
    it('Create has no structural accessibility violations', async () => {
        const { container } = render(<ProductsCreate categories={categories} />);

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('Edit has no structural accessibility violations', async () => {
        const { container } = render(
            <ProductsEdit product={{ data: product }} categories={categories} />,
        );

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('does not post an invalid product and names what is wrong', () => {
        render(<ProductsCreate categories={categories} />);
        fireEvent.change(screen.getByRole('textbox', { name: /^Price/ }), {
            target: { value: '1,200' },
        });
        fireEvent.submit(document.querySelector('form') as HTMLFormElement);

        expect(formPost).not.toHaveBeenCalled();
        expect(document.activeElement?.getAttribute('role')).toBe('alert');
        // The summary names the fields; each sentence appears once, inline.
        expect(document.activeElement?.textContent).toContain('Product name');
        expect(document.activeElement?.textContent).toContain('Category');
        expect(screen.getAllByText('Enter the product name')).toHaveLength(1);
        // "Choose a category" is also the select's placeholder, so count the
        // sentence in the summary rather than in the whole document.
        expect(document.activeElement?.textContent).not.toContain('Enter the product name');
        expect(document.activeElement?.textContent).not.toContain('Choose a category');
    });

    it('keeps the draft, explains a server failure and focuses it', () => {
        render(<ProductsEdit product={{ data: product }} categories={categories} />);
        fireEvent.submit(document.querySelector('form') as HTMLFormElement);
        expect(formPut.mock.calls[0]?.[0]).toBe(`/products/${product.uuid}`);

        act(() => formStore.set({ processing: true }));
        act(() => {
            formPut.mock.calls[0]?.[1].onHttpException?.({ status: 500 });
            formStore.set({ processing: false });
        });

        expect(document.activeElement?.getAttribute('role')).toBe('alert');
        expect(document.activeElement?.textContent).toContain('could not complete the action');
        expect(
            (screen.getByRole('textbox', { name: /^Product name/ }) as HTMLInputElement).value,
        ).toBe('Air mover');
    });

    it('focuses the summary when the server rejects a field', () => {
        render(<ProductsCreate categories={categories} />);

        act(() => formStore.set({ processing: true }));
        act(() =>
            formStore.set({
                processing: false,
                errors: { category_uuid: 'This category is not available.' },
            }),
        );

        expect(document.activeElement?.getAttribute('role')).toBe('alert');
        expect(document.activeElement?.textContent).toContain('Category');
        expect(screen.getAllByText('This category is not available.')).toHaveLength(1);
    });
});

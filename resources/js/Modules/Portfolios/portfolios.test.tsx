// @vitest-environment jsdom
import type { ReactNode } from 'react';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';

type VisitOptions = {
    forceFormData?: boolean;
    onSuccess?: () => void;
    onCancel?: () => void;
    onFinish?: () => void;
    onHttpException?: (response: { status: number }) => void;
};

type Write = (url: string, data: unknown, options: VisitOptions) => void;
type Transform = (data: Record<string, unknown>) => Record<string, unknown>;

const { destroy, patch, post, put, formPost, formPut, formTransform, formStore, page } = vi.hoisted(
    () => {
        // The server's side of a form. A subscribable store, so a change re-renders
        // the way Inertia's own state does, even through memoised parents.
        let state = { processing: false, errors: {} as Record<string, string> };
        const listeners = new Set<() => void>();

        return {
            destroy: vi.fn<(url: string, options: VisitOptions) => void>(),
            patch: vi.fn<Write>(),
            post: vi.fn<Write>(),
            put: vi.fn<Write>(),
            formPost: vi.fn<(url: string, options: VisitOptions) => void>(),
            formPut: vi.fn<(url: string, options: VisitOptions) => void>(),
            formTransform: vi.fn<(callback: Transform) => void>(),
            formStore: {
                get: () => state,
                set: (change: Partial<typeof state>) => {
                    state = { ...state, ...change };
                    listeners.forEach((listener) => listener());
                },
                subscribe: (listener: () => void) => {
                    listeners.add(listener);

                    return () => void listeners.delete(listener);
                },
            },
            page: { url: '/portfolios', props: { errors: {} as Record<string, string> } },
        };
    },
);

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
            put,
            visit: vi.fn<() => void>(),
            reload: vi.fn<() => void>(),
            on: () => () => undefined,
        },
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setData] = useState(initial);
            const server = useSyncExternalStore(formStore.subscribe, formStore.get);

            return {
                data,
                setData: (update: (previous: T) => T) => setData(update),
                errors: server.errors,
                clearErrors: () => undefined,
                processing: server.processing,
                isDirty: data !== initial,
                transform: formTransform,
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

import PortfoliosCreate from '@/pages/Portfolios/Create';
import PortfoliosEdit from '@/pages/Portfolios/Edit';
import PortfoliosIndex from '@/pages/Portfolios/Index';
import PortfoliosShow from '@/pages/Portfolios/Show';
import ProjectTypesCreate from '@/pages/ProjectTypes/Create';
import ProjectTypesIndex from '@/pages/ProjectTypes/Index';
import ProjectTypesShow from '@/pages/ProjectTypes/Show';
import PortfolioGallery from './components/PortfolioGallery';
import PortfolioGalleryManager from './components/PortfolioGalleryManager';
import {
    NO_PROJECT_TYPE,
    PORTFOLIO_MAX_IMAGES,
    portfolioForm,
    portfolioSchema,
    projectTypeValue,
} from './schemas/portfolio';
import { projectTypeForm, projectTypeSchema } from './schemas/projectType';

const projectTypes = [{ value: '0192f0c0-0000-7000-8000-0000000000a1', label: 'Roofing — Repair' }];
const statuses = [
    { value: 'active', label: 'Active' },
    { value: 'inactive', label: 'Inactive' },
];
const categories = [{ value: '0192f0c0-0000-7000-8000-0000000000c1', label: 'Roofing' }];

const portfolio: Modules.Portfolios.Data.PortfolioData = {
    uuid: '0192f0c0-0000-7000-8000-000000000001',
    title: 'Kitchen rebuild',
    description: 'Water damage repair.',
    status: 'active',
    project_type_uuid: projectTypes[0]?.value ?? null,
    project_type_title: 'Repair',
    cover_url: 'https://cdn.example.test/portfolios/a.webp',
    images_count: 3,
    created_by: 'Ada Lovelace',
    created_at: '2026-12-01T10:00:00+00:00',
    updated_at: '2026-12-01T10:00:00+00:00',
    deleted_at: null,
};

const images: Modules.Portfolios.Data.PortfolioImageData[] = ['a', 'b', 'c'].map(
    (letter, position) => ({
        uuid: `0192f0c0-0000-7000-8000-00000000000${letter}`,
        url: `https://cdn.example.test/portfolios/${letter}.webp`,
        position,
    }),
);

const detail: Modules.Portfolios.Data.PortfolioDetailData = { data: portfolio, images };
const deletedPortfolio = { ...portfolio, deleted_at: '2026-12-02T10:00:00+00:00' };

const projectType: Modules.Portfolios.Data.ProjectTypeData = {
    uuid: '0192f0c0-0000-7000-8000-0000000000b1',
    title: 'Repair',
    description: null,
    service_category_uuid: categories[0]?.value ?? '',
    service_category_name: 'Roofing',
    created_by: null,
    created_at: '2026-12-01T10:00:00+00:00',
    updated_at: '2026-12-01T10:00:00+00:00',
    deleted_at: null,
};

const portfolioIndex = (rows: Modules.Portfolios.Data.PortfolioData[] = [portfolio]) => (
    <PortfoliosIndex
        portfolios={{ data: rows, current_page: 1, per_page: 15, total: rows.length }}
        filters={{
            status: null,
            projectType: null,
            createdFrom: null,
            createdTo: null,
            search: null,
            trashed: false,
            sort: 'title',
            page: 1,
            perPage: 15,
        }}
        projectTypes={projectTypes}
        statuses={statuses}
        canCreate
        canView
        canUpdate
        canDelete
        canRestore
        canBulkDelete
        canBulkRestore
    />
);

const png = (name: string, bytes = 8): File =>
    new File([new Uint8Array(bytes)], name, { type: 'image/png' });

const chooseFiles = (files: File[]): void => {
    const input = document.querySelector('input[type="file"]') as HTMLInputElement;

    fireEvent.change(input, { target: { files } });
};

const manager = () => <PortfolioGalleryManager portfolioUuid={portfolio.uuid} images={images} />;

afterEach(() => {
    cleanup();
});

beforeEach(() => {
    vi.clearAllMocks();
    formStore.set({ processing: false, errors: {} });
    page.props.errors = {};
});

describe('portfolio schemas', () => {
    const valid = portfolioForm(projectTypes, portfolio);

    it('requires a title and a known status', () => {
        expect(portfolioSchema.safeParse(valid).success).toBe(true);
        expect(portfolioSchema.safeParse({ ...valid, title: '   ' }).success).toBe(false);
        expect(portfolioSchema.safeParse({ ...valid, status: 'draft' }).success).toBe(false);
    });

    it('accepts only JPEG, PNG or WebP of at most 5 MB, and at most 20 of them', () => {
        const fits = { ...valid, images: [png('a.png')] };
        const gif = { ...valid, images: [new File(['x'], 'a.gif', { type: 'image/gif' })] };
        const big = { ...valid, images: [png('big.png', 5 * 1024 * 1024 + 1)] };
        const many = {
            ...valid,
            images: Array.from({ length: PORTFOLIO_MAX_IMAGES + 1 }, (_, i) => png(`${i}.png`)),
        };

        expect(portfolioSchema.safeParse(fits).success).toBe(true);
        expect(portfolioSchema.safeParse(gif).success).toBe(false);
        expect(portfolioSchema.safeParse(big).success).toBe(false);
        expect(portfolioSchema.safeParse(many).success).toBe(false);
    });

    it('starts on "no project type" when the type is no longer offered, and sends null for it', () => {
        expect(portfolioForm([], portfolio).project_type_uuid).toBe(NO_PROJECT_TYPE);
        expect(projectTypeValue(NO_PROJECT_TYPE)).toBeNull();
        expect(projectTypeValue('abc')).toBe('abc');
    });

    it('requires a category and a title for a project type', () => {
        const form = projectTypeForm(categories, projectType);

        expect(projectTypeSchema.safeParse(form).success).toBe(true);
        expect(projectTypeSchema.safeParse({ ...form, service_category_uuid: '' }).success).toBe(
            false,
        );
        expect(projectTypeForm([], projectType).service_category_uuid).toBe('');
    });
});

describe('PortfoliosIndex', () => {
    it('has no structural accessibility violations and announces the result count', async () => {
        const { container } = render(portfolioIndex());

        expect(container.textContent).toContain('1 portfolio matches the current view.');
        expect(screen.getByRole('link', { name: 'Kitchen rebuild' }).getAttribute('href')).toBe(
            `/portfolios/${portfolio.uuid}`,
        );
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('deletes only after confirming', async () => {
        render(portfolioIndex());
        fireEvent.click(screen.getByRole('button', { name: 'Actions for Kitchen rebuild' }));
        fireEvent.click(await screen.findByRole('menuitem', { name: 'Delete' }));
        expect(destroy).not.toHaveBeenCalled();

        const dialog = await screen.findByRole('dialog');
        const confirm = Array.from(dialog.querySelectorAll('button')).find(
            (button) => button.textContent === 'Delete',
        );
        fireEvent.click(confirm as HTMLButtonElement);

        expect(destroy.mock.calls[0]?.[0]).toBe(`/portfolios/${portfolio.uuid}`);
    });

    it('shows a refused filter instead of passing off stale rows', () => {
        page.props.errors = { project_type: 'The project type field must be a valid UUID.' };
        render(portfolioIndex());

        expect(screen.getByRole('alert').textContent).toContain('valid UUID');
    });
});

describe('PortfoliosShow', () => {
    it('has no structural accessibility violations, with and without a delete', async () => {
        const live = render(
            <PortfoliosShow portfolio={detail} canUpdate canDelete canRestore={false} />,
        );
        expect(await a11yViolations(live.container)).toEqual([]);
        live.unmount();

        const trashed = render(
            <PortfoliosShow
                portfolio={{ data: deletedPortfolio, images }}
                canUpdate={false}
                canDelete={false}
                canRestore
            />,
        );
        expect(screen.getByRole('button', { name: 'Restore' })).toBeTruthy();
        expect(await a11yViolations(trashed.container)).toEqual([]);
    });
});

describe('PortfolioGallery', () => {
    it('opens a viewer and steps through the images with the arrow keys', async () => {
        render(<PortfolioGallery images={images} title="Kitchen rebuild" />);
        fireEvent.click(screen.getByRole('button', { name: 'Open image 1 of 3' }));

        const dialog = await screen.findByRole('dialog');
        expect(dialog.textContent).toContain('Image 1 of 3');

        fireEvent.keyDown(dialog, { key: 'ArrowRight' });
        await waitFor(() => expect(dialog.textContent).toContain('Image 2 of 3'));

        fireEvent.keyDown(dialog, { key: 'ArrowLeft' });
        await waitFor(() => expect(dialog.textContent).toContain('Image 1 of 3'));
    });

    it('says so when there are no images', () => {
        render(<PortfolioGallery images={[]} title="Empty" />);

        expect(screen.getByText('This portfolio has no images.')).toBeTruthy();
    });
});

describe('PortfolioGalleryManager', () => {
    it('has no structural accessibility violations', async () => {
        const { container } = render(manager());

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('opens an image large without saving anything', async () => {
        render(manager());

        fireEvent.click(screen.getByRole('button', { name: 'View image 2' }));

        const dialog = await screen.findByRole('dialog');
        expect(dialog.textContent).toContain('Image 2 of 3');
        expect(put).not.toHaveBeenCalled();
    });

    it('saves a move at once, queues the next one and sends only the latest order', () => {
        render(manager());
        const [a, b, c] = images.map((image) => image.uuid);

        fireEvent.click(screen.getByRole('button', { name: 'Move image 1 later' }));
        expect(put).toHaveBeenCalledTimes(1);
        expect(put.mock.calls[0]?.[0]).toBe(`/portfolios/${portfolio.uuid}/images/order`);
        expect(put.mock.calls[0]?.[1]).toEqual({ order: [b, a, c] });

        // The first write is still in flight: the second move shows, but waits.
        fireEvent.click(screen.getByRole('button', { name: 'Move image 2 later' }));
        expect(put).toHaveBeenCalledTimes(1);

        act(() => put.mock.calls[0]?.[2].onFinish?.());
        expect(put).toHaveBeenCalledTimes(2);
        expect(put.mock.calls[1]?.[1]).toEqual({ order: [b, c, a] });
    });

    it('puts the gallery back and says so when the order cannot be saved', () => {
        render(manager());

        fireEvent.click(screen.getByRole('button', { name: 'Move image 1 later' }));
        expect(screen.getByAltText('Cover item 1').getAttribute('src')).toBe(images[1]?.url);

        act(() => {
            put.mock.calls[0]?.[2].onHttpException?.({ status: 500 });
            put.mock.calls[0]?.[2].onFinish?.();
        });

        expect(screen.getByAltText('Cover item 1').getAttribute('src')).toBe(images[0]?.url);
        // The shared copy for an HTTP failure; the gallery itself is back in the server's order.
        expect(screen.getByRole('alert').textContent).toContain('Try again in a moment');
    });

    it('uploads valid images as multipart form data', () => {
        render(manager());
        const file = png('photo.png');

        chooseFiles([file]);

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0]?.[0]).toBe(`/portfolios/${portfolio.uuid}/images`);
        expect(post.mock.calls[0]?.[1]).toEqual({ images: [file] });
        expect(post.mock.calls[0]?.[2].forceFormData).toBe(true);
    });

    it('refuses an oversized image before it leaves the browser', () => {
        render(manager());

        chooseFiles([png('big.png', 5 * 1024 * 1024 + 1)]);

        expect(post).not.toHaveBeenCalled();
        expect(screen.getByRole('alert').textContent).toContain('5 MB or smaller');
    });

    it('removes an image only after confirming', async () => {
        render(manager());
        fireEvent.click(screen.getByRole('button', { name: 'Remove image 2' }));
        expect(destroy).not.toHaveBeenCalled();

        const dialog = await screen.findByRole('dialog');
        const confirm = Array.from(dialog.querySelectorAll('button')).find(
            (button) => button.textContent === 'Remove',
        );
        fireEvent.click(confirm as HTMLButtonElement);

        expect(destroy.mock.calls[0]?.[0]).toBe(
            `/portfolios/${portfolio.uuid}/images/${images[1]?.uuid}`,
        );
    });

    it('stops offering uploads when the gallery is full', () => {
        const full = Array.from({ length: PORTFOLIO_MAX_IMAGES }, (_, position) => ({
            uuid: `0192f0c0-0000-7000-8000-0000000001${String(position).padStart(2, '0')}`,
            url: `https://cdn.example.test/portfolios/${position}.webp`,
            position,
        }));
        render(<PortfolioGalleryManager portfolioUuid={portfolio.uuid} images={full} />);

        expect(screen.getByText(/The gallery is full/)).toBeTruthy();
        expect(document.querySelector('input[type="file"]')).toBeNull();
    });
});

describe('portfolio form pages', () => {
    it('Create and Edit have no structural accessibility violations', async () => {
        const create = render(<PortfoliosCreate projectTypes={projectTypes} statuses={statuses} />);
        expect(await a11yViolations(create.container)).toEqual([]);
        create.unmount();

        const edit = render(
            <PortfoliosEdit portfolio={detail} projectTypes={projectTypes} statuses={statuses} />,
        );
        expect(await a11yViolations(edit.container)).toEqual([]);
    });

    it('does not post a portfolio without a title and names what is wrong', () => {
        render(<PortfoliosCreate projectTypes={projectTypes} statuses={statuses} />);
        fireEvent.submit(document.querySelector('form') as HTMLFormElement);

        expect(formPost).not.toHaveBeenCalled();
        expect(document.activeElement?.getAttribute('role')).toBe('alert');
        expect(document.activeElement?.textContent).toContain('Title');
    });

    it('creates with the gallery as multipart and "no project type" as null', () => {
        render(<PortfoliosCreate projectTypes={projectTypes} statuses={statuses} />);
        fireEvent.change(screen.getByRole('textbox', { name: /^Title/ }), {
            target: { value: 'Roof job' },
        });
        fireEvent.submit(document.querySelector('form') as HTMLFormElement);

        expect(formPost.mock.calls[0]?.[0]).toBe('/portfolios');
        expect(formPost.mock.calls[0]?.[1].forceFormData).toBe(true);

        const transform = formTransform.mock.calls[0]?.[0];
        expect(transform?.({ title: 'Roof job', project_type_uuid: NO_PROJECT_TYPE })).toEqual({
            title: 'Roof job',
            project_type_uuid: null,
        });
    });

    it('updates the fields only: the gallery has its own routes', () => {
        render(
            <PortfoliosEdit portfolio={detail} projectTypes={projectTypes} statuses={statuses} />,
        );
        fireEvent.submit(document.querySelector('form') as HTMLFormElement);

        expect(formPut.mock.calls[0]?.[0]).toBe(`/portfolios/${portfolio.uuid}`);

        const transform = formTransform.mock.calls[0]?.[0];
        expect(
            transform?.({ ...portfolioForm(projectTypes, portfolio), images: [png('x.png')] }),
        ).toEqual({
            title: 'Kitchen rebuild',
            description: 'Water damage repair.',
            status: 'active',
            project_type_uuid: projectTypes[0]?.value,
        });
    });
});

describe('project type pages', () => {
    const typeIndex = (rows: Modules.Portfolios.Data.ProjectTypeData[] = [projectType]) => (
        <ProjectTypesIndex
            projectTypes={{ data: rows, current_page: 1, per_page: 15, total: rows.length }}
            filters={{
                serviceCategory: null,
                search: null,
                trashed: false,
                sort: 'title',
                page: 1,
                perPage: 15,
            }}
            serviceCategories={categories}
            canCreate
            canView
            canUpdate
            canDelete
            canRestore
            canBulkDelete
            canBulkRestore
        />
    );

    it('Index announces the count, links the record and has no violations', async () => {
        const { container } = render(typeIndex());

        expect(container.textContent).toContain('1 project type matches the current view.');
        expect(screen.getByRole('link', { name: 'Repair' }).getAttribute('href')).toBe(
            `/project-types/${projectType.uuid}`,
        );
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('shows the refusal when a bulk delete is blocked by portfolios', () => {
        page.props.errors = {
            uuids: 'Move or delete the portfolios first. Still in use: Repair (2).',
        };
        render(typeIndex());

        expect(screen.getByRole('alert').textContent).toContain('Still in use');
    });

    it('Show and Create have no structural accessibility violations', async () => {
        const show = render(
            <ProjectTypesShow
                projectType={{ data: projectType }}
                canUpdate
                canDelete
                canRestore={false}
            />,
        );
        expect(await a11yViolations(show.container)).toEqual([]);
        show.unmount();

        const create = render(<ProjectTypesCreate serviceCategories={categories} />);
        expect(await a11yViolations(create.container)).toEqual([]);
    });
});

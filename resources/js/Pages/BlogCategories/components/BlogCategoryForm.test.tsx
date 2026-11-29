// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { BlogCategoryForm as BlogCategoryFormValues } from '@/Modules/Blog/schemas/blogCategory';

const { form, useZodFormMock, setField, router } = vi.hoisted(() => ({
    form: {
        data: {
            blog_category_name: '',
            blog_category_slug: '',
            blog_category_description: '',
            blog_category_image: null,
            status: 'active',
        } as BlogCategoryFormValues,
        post: vi.fn<(url: string, options: unknown) => void>(),
        put: vi.fn<(url: string, options: unknown) => void>(),
        processing: false,
        isDirty: false,
    },
    useZodFormMock: vi.fn<(...args: unknown[]) => unknown>(),
    setField: vi.fn<(field: string, value: unknown) => void>(),
    router: { visit: vi.fn<(url: string) => void>() },
}));

vi.mock('@inertiajs/react', () => ({ router }));
vi.mock('@/lib/forms', () => ({
    useZodForm: (...args: unknown[]) => useZodFormMock(...args),
    useUnsavedChangesWarning: vi.fn<(isDirty: boolean) => void>(),
}));
vi.mock('@/lib/leave-guard', () => ({
    useNavigationGuard: () => ({
        pendingUrl: null,
        confirmLeave: vi.fn<() => void>(),
        cancelLeave: vi.fn<() => void>(),
    }),
}));
vi.mock('@/Components/DataTable', () => ({ CrudDialog: () => null }));
vi.mock('@/Components/Forms', () => ({
    FormErrorSummary: () => null,
    ImageDropzone: ({
        name,
        onFilesChange,
    }: {
        name: string;
        onFilesChange: (files: File[]) => void;
    }) => (
        <input
            id={name}
            name={name}
            type="file"
            aria-label="Category image"
            onChange={(event) => onFilesChange(Array.from(event.target.files ?? []))}
        />
    ),
    SelectField: ({
        label,
        name,
        value,
        onChange,
    }: {
        label: string;
        name: string;
        value: string;
        onChange: (value: string) => void;
    }) => (
        <label htmlFor={name}>
            {label}
            <select id={name} value={value} onChange={(event) => onChange(event.target.value)}>
                <option value="active">Active</option>
                <option value="suspended">Suspended</option>
            </select>
        </label>
    ),
    StickyFormBar: ({ submitLabel, onCancel }: { submitLabel: string; onCancel: () => void }) => (
        <div>
            <button type="submit">{submitLabel}</button>
            <button type="button" onClick={onCancel}>
                Cancel
            </button>
        </div>
    ),
    TextareaField: ({
        label,
        name,
        value,
        onChange,
    }: {
        label: string;
        name: string;
        value: string;
        onChange: (value: string) => void;
    }) => (
        <label htmlFor={name}>
            {label}
            <textarea id={name} value={value} onChange={(event) => onChange(event.target.value)} />
        </label>
    ),
    TextField: ({
        label,
        name,
        value,
        onChange,
    }: {
        label: string;
        name: string;
        value: string;
        onChange: (value: string) => void;
    }) => (
        <label htmlFor={name}>
            {label}
            <input id={name} value={value} onChange={(event) => onChange(event.target.value)} />
        </label>
    ),
}));

import BlogCategoryForm from './BlogCategoryForm';

const category: Modules.Blog.Data.BlogCategoryData = {
    uuid: '0192f0c0-0000-7000-8000-000000000001',
    blog_category_name: 'Water Mitigation',
    blog_category_slug: 'water-mitigation',
    blog_category_description: 'Drying and restoration',
    blog_category_image: null,
    image_url: null,
    status: 'suspended',
    posts_count: 0,
    created_by: null,
    created_at: null,
    updated_at: null,
    deleted_at: null,
};

beforeEach(() => {
    form.data = {
        blog_category_name: '',
        blog_category_slug: '',
        blog_category_description: '',
        blog_category_image: null,
        status: 'active',
    };
    form.processing = false;
    form.isDirty = false;
    form.post.mockClear();
    form.put.mockClear();
    setField.mockClear();
    useZodFormMock.mockReset().mockReturnValue({
        form,
        errors: {},
        submit: (action: () => void) => action(),
        submitAttempts: 0,
        touch: vi.fn<(field: string) => void>(),
        setField,
    });
});

afterEach(cleanup);

describe('BlogCategoryForm', () => {
    it('posts the create form through Inertia', () => {
        const { container } = render(<BlogCategoryForm />);
        const formElement = container.querySelector('form');
        expect(formElement).not.toBeNull();

        fireEvent.submit(formElement as HTMLFormElement);

        expect(useZodFormMock).toHaveBeenCalledWith(
            expect.objectContaining({
                initial: expect.objectContaining({ blog_category_name: '', status: 'active' }),
            }),
        );
        expect(form.post).toHaveBeenCalledWith('/blog-categories', {
            preserveScroll: true,
            preserveState: 'errors',
        });
    });

    it('maps the generated category into the edit form and puts to its UUID route', () => {
        const { container } = render(<BlogCategoryForm category={category} />);
        const formElement = container.querySelector('form');
        expect(formElement).not.toBeNull();

        expect(useZodFormMock).toHaveBeenCalledWith(
            expect.objectContaining({
                initial: expect.objectContaining({
                    blog_category_name: 'Water Mitigation',
                    blog_category_slug: 'water-mitigation',
                    blog_category_description: 'Drying and restoration',
                    status: 'suspended',
                }),
            }),
        );
        fireEvent.submit(formElement as HTMLFormElement);

        expect(form.put).toHaveBeenCalledWith(
            '/blog-categories/0192f0c0-0000-7000-8000-000000000001',
            { preserveScroll: true, preserveState: 'errors' },
        );
    });

    it('passes the selected raster to the single form-state owner', () => {
        render(<BlogCategoryForm />);
        const file = new File(['image'], 'category.png', { type: 'image/png' });

        fireEvent.change(screen.getByLabelText('Category image'), { target: { files: [file] } });

        expect(setField).toHaveBeenCalledWith('blog_category_image', file);
    });

    it('returns to the category after cancelling an edit', () => {
        render(<BlogCategoryForm category={category} />);

        fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));

        expect(router.visit).toHaveBeenCalledWith(
            '/blog-categories/0192f0c0-0000-7000-8000-000000000001',
        );
    });
});

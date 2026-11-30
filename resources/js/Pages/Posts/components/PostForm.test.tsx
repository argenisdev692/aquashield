// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import type { PostForm as PostFormValues } from '@/Modules/Post/schemas/post';

const { form, useZodFormMock, setField, setFields, router } = vi.hoisted(() => ({
    form: {
        data: {} as PostFormValues,
        post: vi.fn<(url: string, options: unknown) => void>(),
        put: vi.fn<(url: string, options: unknown) => void>(),
        transform: vi.fn<(transform: (data: PostFormValues) => unknown) => void>(),
        processing: false,
        isDirty: false,
    },
    useZodFormMock: vi.fn<(...args: unknown[]) => unknown>(),
    setField: vi.fn<(field: string, value: unknown) => void>(),
    setFields: vi.fn<(patch: Partial<PostFormValues>) => void>(),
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
vi.mock('@/Modules/Post/components/PostAiStudio', () => ({
    default: ({
        onApply,
    }: {
        onApply: (
            draft: Modules.Post.Application.DTOs.GeneratedPostContentData,
            uuid: string,
        ) => void;
    }) => (
        <button
            type="button"
            onClick={() =>
                onApply(
                    {
                        title: 'AI title',
                        content: '<p>AI body</p>',
                        excerpt: 'AI excerpt',
                        meta_title: 'AI SEO title',
                        meta_description: 'AI SEO description',
                        meta_keywords: 'ai, post',
                        image_mode: 'full',
                        cover_image_path: 'posts/ai/generation/cover.webp',
                        cover_image_url: 'https://example.com/ai-cover.webp',
                        image_prompts: { background: 'bg', content: 'content' },
                        provider: 'anthropic',
                        seo_score: 90,
                        eeat_score: 88,
                        virality_score: 70,
                        roi_score: 75,
                        human_writing_index: 85,
                        ai_detection_risk: 12,
                        all_scores_pass: true,
                        iterations_required: 2,
                        quality_warning: false,
                        quality_warning_message: null,
                        overall_score_avg: 82,
                        scores: { seo_score: 90 },
                        eeat_analysis: {
                            experience_signals: [],
                            expertise_signals: [],
                            authoritativeness_signals: [],
                            trustworthiness_signals: [],
                        },
                        optimization_suggestions: [],
                        seo_analysis: { primary_keyword: 'water', lsi_keywords: [] },
                        evaluator_provider: 'openai',
                        image_error: null,
                    },
                    '0192f0c0-0000-7000-8000-0000000000aa',
                )
            }
        >
            Apply AI draft
        </button>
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
        confirmLabel?: string;
        onConfirm?: () => void;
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
vi.mock('@/Components/Forms/useFilePreviews', () => ({
    useFilePreviews: (files: File[]) => files.map((file) => ({ file, url: `blob:${file.name}` })),
}));
vi.mock('@/Components/ui/tabs', () => ({
    Tabs: ({ children }: { children: ReactNode }) => <div>{children}</div>,
    TabsList: ({ children }: { children: ReactNode }) => <div>{children}</div>,
    TabsTab: ({ children }: { children: ReactNode }) => <button type="button">{children}</button>,
    TabsPanel: ({ value, children }: { value: string; children: ReactNode }) =>
        value === 'write' ? <div>{children}</div> : null,
}));
vi.mock('@/Components/Forms', () => ({
    FormErrorSummary: () => null,
    FieldShell: ({
        label,
        name = 'field',
        id,
        children,
    }: {
        label: string;
        name?: string;
        id?: string;
        children:
            | ReactNode
            | ((props: { id: string; describedBy?: string; invalid: boolean }) => ReactNode);
    }) => {
        const fieldId = id ?? name;

        return (
            <div>
                <label htmlFor={fieldId}>{label}</label>
                {typeof children === 'function'
                    ? children({ id: fieldId, describedBy: undefined, invalid: false })
                    : children}
            </div>
        );
    },
    FileDropzone: ({
        name,
        onFilesChange,
    }: {
        name: string;
        onFilesChange: (files: File[]) => void;
    }) => (
        <input
            aria-label="Cover image"
            name={name}
            type="file"
            onChange={(event) => onFilesChange(Array.from(event.target.files ?? []))}
        />
    ),
    SelectField: ({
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
        options: { value: string; label: string }[];
    }) => (
        <label htmlFor={name}>
            {label}
            <select
                id={name}
                value={value ?? ''}
                onChange={(event) => onChange(event.target.value)}
            >
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </label>
    ),
    StickyFormBar: ({
        submitLabel,
        onCancel,
        disabled = false,
    }: {
        submitLabel: string;
        onCancel: () => void;
        disabled?: boolean;
    }) => (
        <div>
            <button type="submit" disabled={disabled}>
                {submitLabel}
            </button>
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
vi.mock('./RichTextEditor', () => ({
    default: ({
        value,
        onChange,
        ariaLabel = 'Post content',
    }: {
        value: string;
        onChange?: (value: string) => void;
        ariaLabel?: string;
    }) => (
        <textarea
            aria-label={ariaLabel}
            name="content"
            value={value}
            onChange={(event) => onChange?.(event.target.value)}
        />
    ),
}));

import PostForm from './PostForm';

const categoryOptions: Modules.Post.Application.DTOs.PostCategoryData[] = [
    {
        uuid: '0192f0c0-0000-7000-8000-000000000001',
        name: 'Water Mitigation',
        slug: 'water-mitigation',
    },
];

const aiOptions: Modules.Post.Application.DTOs.PostAiOptionsData = {
    providers: [
        {
            value: 'anthropic',
            label: 'Anthropic · claude-test',
            model: 'claude-test',
            is_default: true,
            configured: true,
            reserved_for_evaluation: false,
        },
    ],
    default_provider: 'anthropic',
    image_provider: 'openai',
    image_model: 'gpt-image-test',
    image_size: '3:2',
    max_iterations: 5,
    daily_generations: 20,
    daily_topic_requests: 40,
};

const post: Modules.Post.Application.DTOs.PostData = {
    uuid: '0192f0c0-0000-7000-8000-000000000002',
    title: 'Existing post',
    slug: 'existing-post',
    content: '<p>Existing body</p>',
    excerpt: 'Existing excerpt',
    cover_image_url: null,
    meta_title: 'Existing SEO title',
    meta_description: 'Existing SEO description',
    meta_keywords: 'water, mitigation',
    category: categoryOptions[0],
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

const emptyValues = (): PostFormValues => ({
    title: '',
    content: '',
    excerpt: '',
    meta_title: '',
    meta_description: '',
    meta_keywords: '',
    category_uuid: categoryOptions[0].uuid,
    status: 'draft',
    scheduled_at: null,
    cover_image: null,
    remove_cover: false,
    generation_uuid: null,
});

beforeEach(() => {
    form.data = emptyValues();
    form.processing = false;
    form.isDirty = false;
    form.post.mockClear();
    form.put.mockClear();
    form.transform.mockClear();
    setField.mockReset().mockImplementation((field, value) => {
        Object.assign(form.data, { [field]: value });
    });
    setFields.mockReset().mockImplementation((patch) => {
        Object.assign(form.data, patch);
    });
    router.visit.mockClear();
    useZodFormMock.mockReset().mockReturnValue({
        form,
        errors: {},
        submit: (action: () => void) => action(),
        submitAttempts: 0,
        touch: vi.fn<(field: string) => void>(),
        setField,
        setFields,
    });
});

afterEach(cleanup);

describe('PostForm', () => {
    it('posts the create form through Inertia', () => {
        const { container } = render(
            <PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} />,
        );

        fireEvent.submit(container.querySelector('form') as HTMLFormElement);

        expect(useZodFormMock).toHaveBeenCalledWith(
            expect.objectContaining({
                initial: expect.objectContaining({
                    category_uuid: categoryOptions[0].uuid,
                    status: 'draft',
                }),
            }),
        );
        expect(form.post).toHaveBeenCalledWith('/posts', {
            preserveScroll: true,
            preserveState: 'errors',
        });

        const transform = form.transform.mock.calls[0]?.[0];
        const payload = transform?.({
            ...emptyValues(),
            status: 'scheduled',
            scheduled_at: '2026-12-01T10:00',
            meta_title: '',
            meta_description: '   ',
            remove_cover: true,
        });

        expect(payload).toEqual(
            expect.objectContaining({
                scheduled_at: new Date('2026-12-01T10:00').toISOString(),
                meta_title: null,
                meta_description: null,
                remove_cover: true,
            }),
        );
    });

    it('maps an existing post into the edit form and puts to its UUID route', () => {
        const { container } = render(
            <PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} post={post} />,
        );

        expect(useZodFormMock).toHaveBeenCalledWith(
            expect.objectContaining({
                initial: expect.objectContaining({
                    title: 'Existing post',
                    content: '<p>Existing body</p>',
                    category_uuid: categoryOptions[0].uuid,
                }),
            }),
        );

        fireEvent.submit(container.querySelector('form') as HTMLFormElement);

        expect(form.put).toHaveBeenCalledWith(`/posts/${post.uuid}`, {
            preserveScroll: true,
            preserveState: 'errors',
        });
    });

    it('serializes editor updates into the top-level content field', () => {
        render(<PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} />);

        fireEvent.change(screen.getByLabelText('Content'), {
            target: { value: '<h2>Updated</h2><p>Body</p>' },
        });

        expect(setField).toHaveBeenCalledWith('content', '<h2>Updated</h2><p>Body</p>');
    });

    it('reveals the schedule field only for scheduled posts', () => {
        const { rerender } = render(
            <PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} />,
        );

        fireEvent.change(screen.getByLabelText('Status'), { target: { value: 'scheduled' } });
        rerender(<PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} />);

        expect(setFields).toHaveBeenCalledWith({ status: 'scheduled', scheduled_at: null });
        expect(screen.getByLabelText('Publication date')).toBeTruthy();

        fireEvent.change(screen.getByLabelText('Status'), { target: { value: 'draft' } });
        rerender(<PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} />);

        expect(setFields).toHaveBeenLastCalledWith({ status: 'draft', scheduled_at: null });
        expect(screen.queryByLabelText('Publication date')).toBeNull();
    });

    it('passes a selected cover to the single form-state owner', () => {
        render(<PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} />);
        const file = new File(['image'], 'cover.png', { type: 'image/png' });

        fireEvent.change(screen.getByLabelText('Cover image'), { target: { files: [file] } });

        expect(setFields).toHaveBeenCalledWith({ cover_image: file, remove_cover: false });
    });

    it('supports removing an existing cover and undoing before save', () => {
        const coveredPost = { ...post, cover_image_url: 'https://example.com/cover.webp' };
        const { rerender } = render(
            <PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} post={coveredPost} />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Remove cover' }));
        rerender(
            <PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} post={coveredPost} />,
        );

        expect(screen.getByText('Cover will be removed when saved.')).toBeTruthy();
        expect(document.activeElement).toBe(screen.getByRole('status'));
        fireEvent.click(screen.getByRole('button', { name: 'Undo' }));
        rerender(
            <PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} post={coveredPost} />,
        );

        expect(screen.queryByText('Cover will be removed when saved.')).toBeNull();
        expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Remove cover' }));
    });

    it('returns focus to the cover preview when a selected image is discarded', () => {
        const { rerender } = render(
            <PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} />,
        );
        const file = new File(['image'], 'cover.png', { type: 'image/png' });

        fireEvent.change(screen.getByLabelText('Cover image'), { target: { files: [file] } });
        rerender(<PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} />);
        fireEvent.click(screen.getByRole('button', { name: 'Remove selected image' }));
        rerender(<PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} />);

        expect(document.activeElement).toBe(screen.getByRole('group', { name: 'Cover preview' }));
    });

    it('copies an applied AI draft and keeps its generation reference', () => {
        render(<PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} />);

        fireEvent.click(screen.getByRole('button', { name: 'Apply AI draft' }));

        expect(setFields).toHaveBeenCalledWith(
            expect.objectContaining({
                title: 'AI title',
                content: '<p>AI body</p>',
                excerpt: 'AI excerpt',
                meta_title: 'AI SEO title',
                meta_description: 'AI SEO description',
                meta_keywords: 'ai, post',
                generation_uuid: '0192f0c0-0000-7000-8000-0000000000aa',
                cover_image: null,
                remove_cover: false,
            }),
        );
        expect(screen.getByAltText('AI title cover')).toHaveProperty(
            'src',
            'https://example.com/ai-cover.webp',
        );
    });

    it('returns to the list after cancelling a create', () => {
        render(<PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} />);

        fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));

        expect(router.visit).toHaveBeenCalledWith('/posts');
    });

    it('keeps a suspended category visible and blocks saving until an active one is chosen', () => {
        const suspendedCategory = {
            uuid: '0192f0c0-0000-7000-8000-000000000009',
            name: 'Retired category',
            slug: 'retired-category',
        };
        const suspendedPost = { ...post, category: suspendedCategory };

        form.data = {
            ...emptyValues(),
            title: post.title,
            content: post.content,
            category_uuid: suspendedCategory.uuid,
        };

        const { rerender } = render(
            <PostForm
                aiOptions={aiOptions}
                categoryOptions={categoryOptions}
                post={suspendedPost}
            />,
        );

        rerender(
            <PostForm
                aiOptions={aiOptions}
                categoryOptions={categoryOptions}
                post={suspendedPost}
            />,
        );

        // The stored value stays visible and is marked, instead of the select
        // showing the placeholder for a field that is not actually empty.
        expect(screen.getByRole('option', { name: 'Retired category (suspended)' })).toBeTruthy();
        expect(screen.getByRole('alert').textContent).toContain('Retired category is suspended');
        expect(
            (screen.getByRole('button', { name: 'Save post' }) as HTMLButtonElement).disabled,
        ).toBe(true);
    });

    it('confirms before saving a published post as a draft', () => {
        const publishedPost: Modules.Post.Application.DTOs.PostData = {
            ...post,
            status: 'published',
        };

        form.data = { ...emptyValues(), title: post.title, status: 'published' };

        const { container, rerender } = render(
            <PostForm
                aiOptions={aiOptions}
                categoryOptions={categoryOptions}
                post={publishedPost}
            />,
        );

        fireEvent.change(screen.getByLabelText('Status'), { target: { value: 'draft' } });
        rerender(
            <PostForm
                aiOptions={aiOptions}
                categoryOptions={categoryOptions}
                post={publishedPost}
            />,
        );
        fireEvent.submit(container.querySelector('form') as HTMLFormElement);

        expect(form.put).not.toHaveBeenCalled();
        expect(screen.getByRole('dialog').textContent).toContain(
            'Remove this post from the public blog?',
        );

        fireEvent.click(screen.getByRole('button', { name: 'Save without publishing' }));

        expect(form.put).toHaveBeenCalledTimes(1);
    });
});

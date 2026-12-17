import { Skeleton } from '@/Components/ui/skeleton';
import { router } from '@inertiajs/react';
import { Eye, Image as ImageIcon, PencilLine, RotateCcw, Sparkles, Trash2 } from 'lucide-react';
import { useEffect, useId, useRef, useState, type SubmitEvent, lazy, Suspense } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import {
    FieldShell,
    FileDropzone,
    FormErrorSummary,
    SelectField,
    StickyFormBar,
    TextareaField,
    TextField,
} from '@/Components/Forms';
import { useFilePreviews } from '@/Components/Forms/useFilePreviews';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Tabs, TabsList, TabsPanel, TabsTab } from '@/Components/ui/tabs';
import { Tag } from '@/Components/ui/tag';
import { focusFieldByName, useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { useNavigationGuard } from '@/lib/leave-guard';
import PostAiStudio from '@/Modules/Post/components/PostAiStudio';
import type { PostAiDraft } from '@/Modules/Post/hooks/usePostAiStudio';
import {
    emptyPostForm,
    isPostStatus,
    postSchema,
    postStatusLabel,
    postStatusOptions,
    toDateTimeLocal,
    toPostForm,
    toPostPayload,
} from '@/Modules/Post/schemas/post';
import PostContent from './PostContent';
import PostStatusTag from './PostStatusTag';

type Post = Modules.Post.Application.DTOs.PostData;
type CategoryOption = Modules.Post.Application.DTOs.PostCategoryData;
type PostAiOptions = Modules.Post.Application.DTOs.PostAiOptionsData;

interface PostFormProps {
    aiOptions: PostAiOptions;
    categoryOptions: CategoryOption[];
    post?: Post;
    returnTo?: string;
}

// The editor is the heaviest part of the page, so the form does not wait for it.
const RichTextEditor = lazy(() => import('./RichTextEditor'));

export default function PostForm({ aiOptions, categoryOptions, post, returnTo }: PostFormProps) {
    const editing = post !== undefined;
    const { form, errors, submit, submitAttempts, touch, setField, setFields } = useZodForm({
        initial: post === undefined ? emptyPostForm(categoryOptions) : toPostForm(post),
        schema: postSchema,
    });
    const [minimumSchedule] = useState(
        () => toDateTimeLocal(new Date().toISOString()) ?? undefined,
    );
    const [activeTab, setActiveTab] = useState<'write' | 'preview'>('write');
    const [unpublishPending, setUnpublishPending] = useState(false);
    const [generatedCoverUrl, setGeneratedCoverUrl] = useState<string | null>(null);
    const contentFocusPending = useRef(false);
    const coverPreviewRef = useRef<HTMLDivElement>(null);
    const coverWarningRef = useRef<HTMLDivElement>(null);
    const removeCoverRef = useRef<HTMLButtonElement>(null);
    const previousRemoveCover = useRef(form.data.remove_cover);
    const previousCoverFile = useRef(form.data.cover_image);
    const coverFiles = form.data.cover_image === null ? [] : [form.data.cover_image];
    const coverPreviews = useFilePreviews(coverFiles);
    const selectedCover = coverPreviews[0];
    const existingCover = post?.cover_image_url ?? null;
    const showExistingCover =
        !form.data.cover_image && !form.data.remove_cover && existingCover !== null;
    const showGeneratedCover =
        !form.data.cover_image && !form.data.remove_cover && generatedCoverUrl !== null;
    const coverUrl =
        selectedCover?.url ??
        (showGeneratedCover ? generatedCoverUrl : showExistingCover ? existingCover : null);

    /*
     * A post whose category was suspended keeps that category in the list (the
     * select must show the stored value) but cannot be saved under it: the
     * server only accepts active categories. Blocking here turns a bare 422 on
     * a field that looked empty into an explained, actionable choice.
     */
    const suspendedCategory =
        post !== undefined &&
        post.category.uuid !== '' &&
        !categoryOptions.some((option) => option.uuid === post.category.uuid)
            ? post.category
            : null;
    const categoryChoices: CategoryOption[] =
        suspendedCategory === null ? categoryOptions : [...categoryOptions, suspendedCategory];
    const categoryIsSuspended =
        suspendedCategory !== null && form.data.category_uuid === suspendedCategory.uuid;

    useUnsavedChangesWarning(form.isDirty);
    const navigationGuard = useNavigationGuard(form.isDirty);
    const destination = returnTo ?? (post === undefined ? '/posts' : `/posts/${post.uuid}`);

    useEffect(() => {
        if (activeTab !== 'write' || !contentFocusPending.current) {
            return;
        }

        focusFieldByName('content');
        contentFocusPending.current = false;
    }, [activeTab]);

    useEffect(() => {
        const previous = previousRemoveCover.current;
        previousRemoveCover.current = form.data.remove_cover;

        if (form.data.remove_cover && !previous) {
            coverWarningRef.current?.focus();
        } else if (!form.data.remove_cover && previous) {
            removeCoverRef.current?.focus();
        }
    }, [form.data.remove_cover]);

    useEffect(() => {
        const previous = previousCoverFile.current;
        previousCoverFile.current = form.data.cover_image;

        if (previous !== null && form.data.cover_image === null) {
            coverPreviewRef.current?.focus();
        }
    }, [form.data.cover_image]);

    const focusErrorField = (field: string): void => {
        if (field === 'content') {
            if (activeTab === 'write') {
                focusFieldByName('content');
            } else {
                contentFocusPending.current = true;
                setActiveTab('write');
            }

            return;
        }

        focusFieldByName(field);
    };

    const save = (): void => {
        submit(() => {
            form.transform((data) => toPostPayload(data));

            if (post === undefined) {
                form.post('/posts', {
                    preserveScroll: true,
                    preserveState: 'errors',
                });

                return;
            }

            form.put(`/posts/${post.uuid}`, {
                preserveScroll: true,
                preserveState: 'errors',
            });
        });
    };

    const onSubmit = (event: SubmitEvent<HTMLFormElement>): void => {
        event.preventDefault();

        /*
         * Leaving `published` is the one save that changes what visitors see:
         * the post drops out of the public feed and the server clears its
         * publication date. A single dropdown must not do that silently.
         */
        if (post?.status === 'published' && form.data.status !== 'published') {
            setUnpublishPending(true);

            return;
        }

        save();
    };

    const changeStatus = (value: string | null): void => {
        const status = value ?? '';

        if (!isPostStatus(status)) {
            return;
        }

        setFields({
            status,
            scheduled_at: status === 'scheduled' ? form.data.scheduled_at : null,
        });
    };

    /**
     * Copy a reviewed AI draft into the form. The generation UUID is kept so
     * the server attaches the AI metadata and the managed cover; the cover is
     * resolved server-side from that generation, so no storage path is sent.
     */
    const applyAiDraft = (draft: PostAiDraft, generationUuid: string): void => {
        setFields({
            title: draft.title,
            content: draft.content,
            excerpt: draft.excerpt,
            meta_title: draft.meta_title,
            meta_description: draft.meta_description,
            meta_keywords: draft.meta_keywords,
            cover_image: null,
            remove_cover: false,
            generation_uuid: generationUuid,
        });
        setGeneratedCoverUrl(draft.cover_image_url);
    };

    return (
        <>
            <form
                onSubmit={onSubmit}
                className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] lg:items-start"
                noValidate
                aria-busy={form.processing}
            >
                <div className="lg:col-span-2">
                    <FormErrorSummary
                        errors={errors}
                        labels={{
                            title: 'Title',
                            content: 'Content',
                            excerpt: 'Excerpt',
                            meta_title: 'SEO title',
                            meta_description: 'SEO description',
                            meta_keywords: 'SEO keywords',
                            category_uuid: 'Category',
                            status: 'Status',
                            scheduled_at: 'Publication date',
                            cover_image: 'Cover image',
                            message: 'Post',
                        }}
                        submitAttempts={submitAttempts}
                        onFieldFocus={focusErrorField}
                    />
                </div>

                <div className="lg:col-span-2">
                    <PostAiStudio
                        aiOptions={aiOptions}
                        categoryUuid={form.data.category_uuid}
                        disabled={form.processing}
                        onApply={applyAiDraft}
                    />
                </div>

                <Card className="min-w-0 overflow-hidden">
                    <CardHeader className="border-b border-aq-shell-line">
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <CardTitle>Article</CardTitle>
                                <CardDescription>
                                    Write the reader-facing content and preview it before
                                    publishing.
                                </CardDescription>
                            </div>
                            {post?.is_ai_generated ? (
                                <Tag variant="default" className="shrink-0">
                                    <Sparkles className="mr-1 size-3" aria-hidden="true" />
                                    AI assisted
                                </Tag>
                            ) : null}
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-5 p-4 sm:p-6">
                        <TextField
                            label="Post title"
                            name="title"
                            value={form.data.title}
                            onChange={(value) => setField('title', value)}
                            onBlur={() => touch('title')}
                            error={errors.title}
                            placeholder="How to document water damage correctly"
                            required
                            maxLength={180}
                            autoFocus={!editing}
                            disabled={form.processing}
                        />

                        <TextareaField
                            label="Excerpt"
                            name="excerpt"
                            value={form.data.excerpt}
                            onChange={(value) => setField('excerpt', value)}
                            onBlur={() => touch('excerpt')}
                            error={errors.excerpt}
                            hint="Optional summary used in listings and search results."
                            rows={3}
                            maxLength={500}
                            disabled={form.processing}
                        />

                        <Tabs
                            value={activeTab}
                            onValueChange={(value) =>
                                setActiveTab(value === 'preview' ? 'preview' : 'write')
                            }
                            className="min-w-0"
                        >
                            <TabsList className="mb-4 rounded-lg border border-aq-shell-line bg-surface-50 px-1 dark:bg-surface-950">
                                <TabsTab value="write">
                                    <PencilLine className="size-4" aria-hidden="true" />
                                    Write
                                </TabsTab>
                                <TabsTab value="preview">
                                    <Eye className="size-4" aria-hidden="true" />
                                    Preview
                                </TabsTab>
                            </TabsList>

                            <TabsPanel value="write" keepMounted padded={false}>
                                <FieldShell
                                    label="Content"
                                    name="content"
                                    labelAs="group"
                                    hint="H2/H3, bold, italic, links, lists and quotes are supported."
                                    error={errors.content}
                                    required
                                >
                                    {({ id, describedBy, labelledBy, invalid }) => (
                                        <Suspense
                                            fallback={<Skeleton className="h-80 rounded-lg" />}
                                        >
                                            <RichTextEditor
                                                id={id}
                                                name="content"
                                                required
                                                value={form.data.content}
                                                onChange={(value) => setField('content', value)}
                                                onBlur={() => touch('content')}
                                                ariaLabel="Content"
                                                labelledBy={labelledBy}
                                                describedBy={describedBy}
                                                invalid={invalid}
                                                disabled={form.processing}
                                            />
                                        </Suspense>
                                    )}
                                </FieldShell>
                            </TabsPanel>

                            <TabsPanel value="preview" keepMounted={false} padded={false}>
                                <section aria-label="Post preview">
                                    <article className="rounded-xl border border-aq-content-line bg-surface-0 p-5 dark:bg-surface-900 sm:p-8">
                                        <div className="mb-6 flex flex-wrap items-center gap-2">
                                            <PostStatusTag status={form.data.status} />
                                            <span className="text-xs text-surface-500 dark:text-surface-300">
                                                Preview · not saved
                                            </span>
                                        </div>
                                        {/* The page owns the <h1>; the preview is a level-2 block. */}
                                        <h2 className="text-3xl font-semibold tracking-tight text-surface-900 dark:text-surface-0 sm:text-4xl">
                                            {form.data.title || 'Untitled post'}
                                        </h2>
                                        {form.data.excerpt ? (
                                            <p className="mt-4 text-lg text-surface-600 dark:text-surface-300">
                                                {form.data.excerpt}
                                            </p>
                                        ) : null}
                                        <div className="mt-8 border-t border-aq-shell-line pt-8">
                                            <PostContent html={form.data.content} />
                                        </div>
                                    </article>
                                </section>
                            </TabsPanel>
                        </Tabs>
                    </CardContent>
                </Card>

                <aside className="flex min-w-0 flex-col gap-4 lg:sticky lg:top-20">
                    <Card size="sm">
                        <CardHeader>
                            <CardTitle>Publish</CardTitle>
                            <CardDescription>Control visibility and timing.</CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            <SelectField
                                label="Status"
                                name="status"
                                value={form.data.status}
                                onChange={changeStatus}
                                onBlur={() => touch('status')}
                                options={postStatusOptions}
                                error={errors.status}
                                required
                                disabled={form.processing}
                            />

                            <SelectField
                                label="Category"
                                name="category_uuid"
                                value={form.data.category_uuid || null}
                                onChange={(value) => setField('category_uuid', value ?? '')}
                                onBlur={() => touch('category_uuid')}
                                options={categoryChoices.map((category) => ({
                                    value: category.uuid,
                                    label:
                                        category.uuid === suspendedCategory?.uuid
                                            ? `${category.name} (suspended)`
                                            : category.name,
                                }))}
                                placeholder={
                                    categoryChoices.length === 0
                                        ? 'No active categories'
                                        : 'Choose a category'
                                }
                                error={errors.category_uuid}
                                required
                                disabled={form.processing || categoryChoices.length === 0}
                            />

                            {categoryIsSuspended && suspendedCategory !== null ? (
                                <p
                                    role="alert"
                                    className="rounded-lg bg-aq-warning/10 p-3 text-xs text-aq-warning-strong"
                                >
                                    {suspendedCategory.name} is suspended. Choose an active category
                                    to save this post.
                                </p>
                            ) : null}

                            {categoryOptions.length === 0 ? (
                                <p
                                    role="alert"
                                    className="rounded-lg bg-aq-warning/10 p-3 text-xs text-aq-warning-strong"
                                >
                                    Create an active blog category before saving a post.
                                </p>
                            ) : null}

                            {form.data.status === 'scheduled' ? (
                                <ScheduleField
                                    value={form.data.scheduled_at}
                                    onChange={(value) => setField('scheduled_at', value)}
                                    onBlur={() => touch('scheduled_at')}
                                    error={errors.scheduled_at}
                                    min={minimumSchedule}
                                    disabled={form.processing}
                                />
                            ) : null}
                        </CardContent>
                    </Card>

                    <Card size="sm">
                        <CardHeader>
                            <CardTitle>Cover image</CardTitle>
                            <CardDescription>
                                Optional 16:9 artwork for listings and articles.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            <div
                                ref={coverPreviewRef}
                                role="group"
                                aria-label="Cover preview"
                                tabIndex={-1}
                                className="relative aspect-video overflow-hidden rounded-xl border border-aq-content-line bg-surface-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:bg-surface-800"
                            >
                                {coverUrl ? (
                                    <img
                                        src={coverUrl}
                                        alt={`${form.data.title || 'Post'} cover`}
                                        className="size-full object-cover"
                                    />
                                ) : (
                                    <div className="flex size-full flex-col items-center justify-center gap-2 text-surface-500 dark:text-surface-300">
                                        <ImageIcon className="size-8" aria-hidden="true" />
                                        <span className="text-xs">No cover selected</span>
                                    </div>
                                )}
                            </div>

                            {form.data.remove_cover && existingCover ? (
                                <div
                                    ref={coverWarningRef}
                                    role="status"
                                    tabIndex={-1}
                                    className="flex items-center justify-between gap-2 rounded-lg bg-aq-warning/10 p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
                                >
                                    <p className="text-xs text-aq-warning-strong">
                                        Cover will be removed when saved.
                                    </p>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="xs"
                                        onClick={() => setField('remove_cover', false)}
                                        disabled={form.processing}
                                    >
                                        <RotateCcw aria-hidden="true" />
                                        Undo
                                    </Button>
                                </div>
                            ) : null}

                            {coverUrl ? (
                                <Button
                                    ref={removeCoverRef}
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => {
                                        if (form.data.cover_image) {
                                            setFields({ cover_image: null, remove_cover: false });
                                        } else {
                                            setField('remove_cover', true);
                                        }
                                    }}
                                    disabled={form.processing}
                                >
                                    <Trash2 aria-hidden="true" />
                                    {form.data.cover_image
                                        ? 'Remove selected image'
                                        : 'Remove cover'}
                                </Button>
                            ) : null}

                            <FileDropzone
                                label="Cover image"
                                name="cover_image"
                                files={coverFiles}
                                onFilesChange={(files) =>
                                    setFields({
                                        cover_image: files[0] ?? null,
                                        remove_cover: false,
                                    })
                                }
                                accept="image/jpeg,image/png,image/webp"
                                maxSizeMb={4}
                                maxFiles={1}
                                onBlur={() => touch('cover_image')}
                                error={errors.cover_image}
                                hint="JPEG, PNG or WebP · up to 4 MB. The server validates dimensions and re-encodes the image."
                                disabled={form.processing}
                            />
                        </CardContent>
                    </Card>

                    <Card size="sm">
                        <CardHeader>
                            <CardTitle>Search appearance</CardTitle>
                            <CardDescription>
                                Optional metadata for search and social previews.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            <TextField
                                label="SEO title"
                                name="meta_title"
                                value={form.data.meta_title}
                                onChange={(value) => setField('meta_title', value)}
                                onBlur={() => touch('meta_title')}
                                error={errors.meta_title}
                                hint={`${form.data.meta_title.length}/180 characters`}
                                maxLength={180}
                                disabled={form.processing}
                            />
                            <TextareaField
                                label="SEO description"
                                name="meta_description"
                                value={form.data.meta_description}
                                onChange={(value) => setField('meta_description', value)}
                                onBlur={() => touch('meta_description')}
                                error={errors.meta_description}
                                hint={`${form.data.meta_description.length}/320 characters`}
                                rows={4}
                                maxLength={320}
                                disabled={form.processing}
                            />
                            <TextField
                                label="SEO keywords"
                                name="meta_keywords"
                                value={form.data.meta_keywords}
                                onChange={(value) => setField('meta_keywords', value)}
                                onBlur={() => touch('meta_keywords')}
                                error={errors.meta_keywords}
                                hint="Comma-separated phrases."
                                maxLength={500}
                                disabled={form.processing}
                            />
                        </CardContent>
                    </Card>

                    {post?.is_ai_generated ? (
                        <Card size="sm">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Sparkles
                                        className="size-4 text-aq-accent-text"
                                        aria-hidden="true"
                                    />
                                    Content quality
                                </CardTitle>
                                <CardDescription>
                                    Scores from the assisted drafting workflow.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4 sm:grid-cols-2 lg:grid-cols-1">
                                <QualityMetric label="SEO" value={post.seo_score} />
                                <QualityMetric label="E-E-A-T" value={post.eeat_score} />
                                <QualityMetric
                                    label="Human writing"
                                    value={post.human_writing_index}
                                />
                                <QualityMetric
                                    label="AI detection risk"
                                    value={post.ai_detection_risk}
                                />
                            </CardContent>
                        </Card>
                    ) : null}
                </aside>

                <StickyFormBar
                    className="lg:col-span-2"
                    summary={`${form.data.title || 'Untitled post'} · ${postStatusLabel(form.data.status)}`}
                    isDirty={form.isDirty}
                    processing={form.processing}
                    submitLabel={editing ? 'Save post' : 'Create post'}
                    cancelLabel="Cancel"
                    onCancel={() => router.visit(destination)}
                    idleLabel={editing ? 'Post loaded' : 'New post'}
                    idleTone="neutral"
                    processingLabel={editing ? 'Saving post…' : 'Creating post…'}
                    disabled={categoryChoices.length === 0 || categoryIsSuspended}
                />
            </form>

            <CrudDialog
                open={unpublishPending}
                onOpenChange={(open) => {
                    if (!open) {
                        setUnpublishPending(false);
                    }
                }}
                title="Remove this post from the public blog?"
                description="Saving it as a draft or scheduled post takes it off the public blog."
                confirmLabel="Save without publishing"
                cancelLabel="Keep published"
                confirmVariant="destructive"
                onConfirm={() => {
                    setUnpublishPending(false);
                    save();
                }}
            >
                <p className="text-sm text-surface-700 dark:text-surface-200">
                    The article and its SEO settings stay here, but the publication date is cleared.
                    Publishing again later sets a new date.
                </p>
            </CrudDialog>

            <CrudDialog
                open={navigationGuard.pendingUrl !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        navigationGuard.cancelLeave();
                    }
                }}
                title="Discard changes?"
                description="This post has unsaved changes. Leaving now discards them."
                confirmLabel="Discard changes"
                cancelLabel="Keep editing"
                confirmVariant="destructive"
                onConfirm={navigationGuard.confirmLeave}
            >
                <p className="text-sm text-surface-700 dark:text-surface-200">
                    The unsaved title, content and settings will be lost.
                </p>
            </CrudDialog>
        </>
    );
}

function ScheduleField({
    value,
    onChange,
    onBlur,
    error,
    min,
    disabled,
}: {
    value: string | null;
    onChange: (value: string | null) => void;
    onBlur: () => void;
    error?: string;
    min?: string;
    disabled: boolean;
}) {
    const uid = useId();
    const id = `scheduled-at-${uid}`;

    return (
        <FieldShell
            id={id}
            label="Publication date"
            name="scheduled_at"
            hint="Choose a future local time. It is converted to UTC when saved."
            error={error}
            required
        >
            {({ describedBy, invalid }) => (
                <Input
                    id={id}
                    name="scheduled_at"
                    type="datetime-local"
                    value={value ?? ''}
                    min={min}
                    onChange={(event) =>
                        onChange(event.target.value === '' ? null : event.target.value)
                    }
                    onBlur={onBlur}
                    disabled={disabled}
                    aria-invalid={invalid || undefined}
                    aria-describedby={describedBy}
                    className={error ? 'border-aq-danger' : undefined}
                />
            )}
        </FieldShell>
    );
}

function QualityMetric({ label, value }: { label: string; value: number | null }) {
    if (value === null) {
        return null;
    }

    const score = Math.min(100, Math.max(0, value));

    return (
        <div className="flex flex-col gap-1.5">
            <div className="flex items-center justify-between gap-3 text-xs">
                <span className="font-medium text-surface-700 dark:text-surface-200">{label}</span>
                <span className="tabular-nums text-surface-500 dark:text-surface-300">
                    {score}/100
                </span>
            </div>
            <div
                role="meter"
                aria-label={label}
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={score}
                className="h-1.5 overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
            >
                <span
                    className="block h-full rounded-full bg-aq-accent"
                    style={{ width: `${score}%` }}
                />
            </div>
        </div>
    );
}

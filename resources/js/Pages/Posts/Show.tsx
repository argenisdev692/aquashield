import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarClock,
    Eye,
    Pencil,
    RotateCcw,
    Sparkles,
    Trash2,
    UserRound,
} from 'lucide-react';
import { useId, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/date';
import { httpErrorCopy, NETWORK_ERROR_COPY } from '@/lib/inertia-errors';
import PostContent from './components/PostContent';
import PostStatusTag from './components/PostStatusTag';

type ShowPostProps = {
    post: { data: Modules.Post.Application.DTOs.PostData };
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
    returnTo: string;
};

export default function PostsShow({
    post,
    canUpdate,
    canDelete,
    canRestore,
    returnTo,
}: ShowPostProps) {
    const record = post.data;
    const titleId = useId();
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deletePending, setDeletePending] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const [restorePending, setRestorePending] = useState(false);
    const [actionError, setActionError] = useState<string | null>(null);

    const confirmDelete = (): void => {
        if (deletePending) {
            return;
        }

        setDeletePending(true);
        setDeleteError(null);
        router.delete(`/posts/${record.uuid}`, {
            preserveScroll: true,
            onError: (errors) =>
                setDeleteError(
                    Object.values(errors)[0] ?? 'The post could not be deleted. Try again.',
                ),
            onHttpException: (response) => {
                setDeleteError(httpErrorCopy(response.status));

                return false;
            },
            onNetworkError: () => {
                setDeleteError(NETWORK_ERROR_COPY);

                return false;
            },
            onSuccess: () => setDeleteOpen(false),
            onFinish: () => setDeletePending(false),
        });
    };

    const restore = (): void => {
        if (restorePending) {
            return;
        }

        setRestorePending(true);
        setActionError(null);
        router.patch(
            `/posts/${record.uuid}/restore`,
            {},
            {
                preserveScroll: true,
                onError: (errors) =>
                    setActionError(
                        Object.values(errors)[0] ?? 'The post could not be restored. Try again.',
                    ),
                onHttpException: (response) => {
                    setActionError(httpErrorCopy(response.status));

                    return false;
                },
                onNetworkError: () => {
                    setActionError(NETWORK_ERROR_COPY);

                    return false;
                },
                onFinish: () => setRestorePending(false),
            },
        );
    };

    return (
        <AppLayout
            title="Post preview"
            subtitle={record.slug}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        render={<Link href={returnTo} />}
                        nativeButton={false}
                        variant="outline"
                        size="header"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Back
                    </Button>
                    {canUpdate ? (
                        <Button
                            render={<Link href={`/posts/${record.uuid}/edit`} />}
                            nativeButton={false}
                            size="header"
                        >
                            <Pencil className="size-4" aria-hidden="true" />
                            Edit post
                        </Button>
                    ) : null}
                    {canDelete ? (
                        <Button
                            type="button"
                            variant="destructive"
                            size="header"
                            onClick={() => {
                                setDeleteError(null);
                                setDeleteOpen(true);
                            }}
                        >
                            <Trash2 className="size-4" aria-hidden="true" />
                            Delete
                        </Button>
                    ) : null}
                </div>
            }
        >
            <Head title={`${record.title} · Post`} />

            <div className="flex flex-col gap-6">
                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <PostStatusTag status={record.status} deleted={record.is_deleted} />
                        {record.is_ai_generated ? (
                            <span className="inline-flex items-center gap-1 text-xs font-medium text-aq-accent-text">
                                <Sparkles className="size-3.5" aria-hidden="true" />
                                AI assisted
                            </span>
                        ) : null}
                    </div>
                    {/* The shell owns the page <h1>; the article title is the next level. */}
                    <h2
                        id={titleId}
                        className="mt-3 max-w-4xl text-3xl font-semibold tracking-tight text-surface-900 dark:text-surface-0 sm:text-4xl"
                    >
                        {record.title}
                    </h2>
                    {record.excerpt ? (
                        <p className="mt-3 max-w-3xl text-lg text-surface-600 dark:text-surface-300">
                            {record.excerpt}
                        </p>
                    ) : null}
                </div>

                {record.is_deleted ? (
                    <div className="flex flex-col gap-3 rounded-xl border border-aq-warning/30 bg-aq-warning/10 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-sm text-aq-warning-strong">
                            This post is deleted and hidden from public reads.
                        </p>
                        {canRestore ? (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={restore}
                                disabled={restorePending}
                            >
                                <RotateCcw className="size-4" aria-hidden="true" />
                                {restorePending ? 'Restoring…' : 'Restore post'}
                            </Button>
                        ) : null}
                    </div>
                ) : null}

                {actionError ? (
                    <p
                        role="alert"
                        className="rounded-lg bg-aq-danger/10 p-3 text-sm text-aq-danger-strong"
                    >
                        {actionError}
                    </p>
                ) : null}

                <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] lg:items-start">
                    <article aria-labelledby={titleId} className="min-w-0">
                        <Card className="overflow-hidden">
                            {record.cover_image_url ? (
                                <img
                                    src={record.cover_image_url}
                                    alt={`${record.title} cover`}
                                    className="aspect-[16/9] w-full object-cover"
                                />
                            ) : null}
                            <CardContent className="p-5 sm:p-8 lg:p-10">
                                <div className="mb-8 flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-aq-shell-line pb-5 text-xs text-surface-500 dark:text-surface-300">
                                    <span className="inline-flex items-center gap-1.5">
                                        <Eye className="size-3.5" aria-hidden="true" />
                                        {record.category.name}
                                    </span>
                                    <span className="inline-flex items-center gap-1.5">
                                        <UserRound className="size-3.5" aria-hidden="true" />
                                        {record.author_name ?? 'Unknown author'}
                                    </span>
                                    {record.published_at ? (
                                        <span className="inline-flex items-center gap-1.5">
                                            <CalendarClock
                                                className="size-3.5"
                                                aria-hidden="true"
                                            />
                                            {formatDateTime(record.published_at)}
                                        </span>
                                    ) : null}
                                </div>
                                <PostContent html={record.content} />
                            </CardContent>
                        </Card>
                    </article>

                    <aside className="flex min-w-0 flex-col gap-4 lg:sticky lg:top-20">
                        <Card size="sm">
                            <CardHeader>
                                <CardTitle>Publishing</CardTitle>
                                <CardDescription>Lifecycle and ownership.</CardDescription>
                            </CardHeader>
                            <CardContent className="flex flex-col gap-3 text-sm">
                                <DetailRow
                                    label="Status"
                                    value={
                                        <PostStatusTag
                                            status={record.status}
                                            deleted={record.is_deleted}
                                        />
                                    }
                                />
                                <DetailRow label="Category" value={record.category.name} />
                                <DetailRow
                                    label="Author"
                                    value={record.author_name ?? 'Unknown author'}
                                />
                                <DetailRow
                                    label="Scheduled"
                                    value={formatDateTime(record.scheduled_at) || 'Not scheduled'}
                                />
                                <DetailRow
                                    label="Published"
                                    value={formatDateTime(record.published_at) || 'Not published'}
                                />
                            </CardContent>
                        </Card>

                        <Card size="sm">
                            <CardHeader>
                                <CardTitle>Search appearance</CardTitle>
                                <CardDescription>Metadata stored with this post.</CardDescription>
                            </CardHeader>
                            <CardContent className="flex flex-col gap-4">
                                <DetailBlock label="SEO title" value={record.meta_title} />
                                <DetailBlock
                                    label="SEO description"
                                    value={record.meta_description}
                                />
                                <DetailBlock label="SEO keywords" value={record.meta_keywords} />
                            </CardContent>
                        </Card>

                        {record.is_ai_generated ? (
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
                                <CardContent className="grid grid-cols-2 gap-3">
                                    <Score label="SEO" value={record.seo_score} />
                                    <Score label="E-E-A-T" value={record.eeat_score} />
                                    <Score label="Human" value={record.human_writing_index} />
                                    <Score label="AI risk" value={record.ai_detection_risk} />
                                </CardContent>
                            </Card>
                        ) : null}
                    </aside>
                </div>
            </div>

            <CrudDialog
                open={deleteOpen}
                onOpenChange={(open) => {
                    if (!open && !deletePending) {
                        setDeleteOpen(false);
                    }
                }}
                title={`Delete ${record.title}?`}
                description="The post is soft-deleted and can be restored later. Public blog reads stop immediately."
                confirmLabel="Delete post"
                confirmVariant="destructive"
                loading={deletePending}
                error={deleteError}
                onConfirm={confirmDelete}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">{record.slug}</p>
            </CrudDialog>
        </AppLayout>
    );
}

function DetailRow({ label, value }: { label: string; value: React.ReactNode }) {
    return (
        <div className="flex items-start justify-between gap-3">
            <span className="text-surface-500 dark:text-surface-300">{label}</span>
            <span className="text-right font-medium text-surface-800 dark:text-surface-100">
                {value}
            </span>
        </div>
    );
}

function DetailBlock({ label, value }: { label: string; value: string | null }) {
    return (
        <div className="flex flex-col gap-1">
            <span className="text-xs font-medium text-surface-500 dark:text-surface-300">
                {label}
            </span>
            <p className="text-sm break-words text-surface-700 dark:text-surface-200">
                {value || 'Not set'}
            </p>
        </div>
    );
}

function Score({ label, value }: { label: string; value: number | null }) {
    return (
        <div className="rounded-lg bg-surface-50 p-3 dark:bg-surface-800">
            <p className="text-xs text-surface-500 dark:text-surface-300">{label}</p>
            <p className="mt-1 text-lg font-semibold tabular-nums text-surface-900 dark:text-surface-0">
                {value ?? '—'}
                {value !== null ? (
                    <span className="text-xs font-normal text-surface-400">/100</span>
                ) : null}
            </p>
        </div>
    );
}

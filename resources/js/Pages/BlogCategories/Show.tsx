import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Loader2, Pencil, RotateCcw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/date';
import { httpErrorCopy, NETWORK_ERROR_COPY } from '@/lib/inertia-errors';

interface BlogCategoriesShowProps {
    category: Modules.Blog.Data.BlogCategoryDetailData;
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
}

export default function BlogCategoriesShow({
    category,
    canUpdate,
    canDelete,
    canRestore,
}: BlogCategoriesShowProps) {
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deletePending, setDeletePending] = useState(false);
    const [restorePending, setRestorePending] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const [actionError, setActionError] = useState<string | null>(null);
    const deleted = category.data.deleted_at !== null;

    const reportFailure = (errors: Record<string, string>): void => {
        setActionError(Object.values(errors)[0] ?? 'The action could not be completed. Try again.');
    };

    const confirmDelete = (): void => {
        if (deletePending) {
            return;
        }

        setDeletePending(true);
        setActionError(null);
        setDeleteError(null);
        router.delete(`/blog-categories/${category.data.uuid}`, {
            preserveScroll: true,
            /*
             * `onError` only fires when the response carries a validation bag.
             * This route has no rules, so permission, missing-row and server
             * failures arrive through the transport callbacks — and the
             * dialog must stay open with the message inside it.
             */
            onError: (errors) =>
                setDeleteError(
                    Object.values(errors)[0] ?? 'The category could not be deleted. Try again.',
                ),
            onHttpException: (response) => {
                setDeleteError(httpErrorCopy(response.status));

                return false;
            },
            onNetworkError: () => {
                setDeleteError(NETWORK_ERROR_COPY);

                return false;
            },
            onSuccess: () => {
                setDeleteOpen(false);
                setDeletePending(false);
            },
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
            `/blog-categories/${category.data.uuid}/restore`,
            {},
            {
                preserveScroll: true,
                onError: reportFailure,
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
            title={category.data.blog_category_name}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        render={<Link href="/blog-categories" />}
                        nativeButton={false}
                        variant="outline"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Categories
                    </Button>
                    {canUpdate && !deleted ? (
                        <Button
                            render={<Link href={`/blog-categories/${category.data.uuid}/edit`} />}
                            nativeButton={false}
                        >
                            <Pencil className="size-4" aria-hidden="true" />
                            Edit
                        </Button>
                    ) : null}
                    {canRestore && deleted ? (
                        <Button
                            type="button"
                            onClick={restore}
                            disabled={restorePending}
                            aria-busy={restorePending || undefined}
                        >
                            {restorePending ? (
                                <Loader2
                                    className="size-4 animate-spin motion-reduce:animate-none"
                                    aria-hidden="true"
                                />
                            ) : (
                                <RotateCcw className="size-4" aria-hidden="true" />
                            )}
                            {restorePending ? 'Restoring…' : 'Restore'}
                        </Button>
                    ) : null}
                    {canDelete && !deleted ? (
                        <Button
                            type="button"
                            variant="destructive"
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
            <Head title={category.data.blog_category_name} />

            <div className="flex flex-col gap-6">
                {actionError !== null ? (
                    <p
                        role="alert"
                        className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                    >
                        {actionError}
                    </p>
                ) : null}

                <Card>
                    <CardHeader>
                        <CardTitle className="flex flex-wrap items-center gap-2">
                            {category.data.blog_category_name}
                            <Tag
                                variant={
                                    deleted
                                        ? 'destructive'
                                        : category.data.status === 'active'
                                          ? 'success'
                                          : 'warning'
                                }
                            >
                                {deleted
                                    ? 'Deleted'
                                    : category.data.status === 'active'
                                      ? 'Active'
                                      : 'Suspended'}
                            </Tag>
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-6 lg:grid-cols-[12rem_1fr]">
                        {category.data.image_url ? (
                            <img
                                src={category.data.image_url}
                                alt={`${category.data.blog_category_name} category`}
                                className="aspect-square w-full rounded-lg object-cover"
                            />
                        ) : null}

                        <dl className="grid gap-5 sm:grid-cols-2">
                            <div>
                                <dt className="text-xs font-medium tracking-wide text-surface-500 dark:text-surface-300">
                                    Slug
                                </dt>
                                <dd className="mt-1 font-mono text-sm break-all">
                                    {category.data.blog_category_slug}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs font-medium tracking-wide text-surface-500 dark:text-surface-300">
                                    Posts
                                </dt>
                                <dd className="mt-1 text-sm tabular-nums">
                                    {category.data.posts_count}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs font-medium tracking-wide text-surface-500 dark:text-surface-300">
                                    Created by
                                </dt>
                                <dd className="mt-1 text-sm">{category.data.created_by ?? '—'}</dd>
                            </div>
                            <div className="sm:col-span-2">
                                <dt className="text-xs font-medium tracking-wide text-surface-500 dark:text-surface-300">
                                    Description
                                </dt>
                                <dd className="mt-1 text-sm whitespace-pre-wrap">
                                    {category.data.blog_category_description ??
                                        'No description has been added.'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs font-medium tracking-wide text-surface-500 dark:text-surface-300">
                                    Created
                                </dt>
                                <dd className="mt-1 text-sm tabular-nums">
                                    {formatDateTime(category.data.created_at) || '—'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs font-medium tracking-wide text-surface-500 dark:text-surface-300">
                                    Updated
                                </dt>
                                <dd className="mt-1 text-sm tabular-nums">
                                    {formatDateTime(category.data.updated_at) || '—'}
                                </dd>
                            </div>
                            {deleted ? (
                                <div>
                                    <dt className="text-xs font-medium tracking-wide text-surface-500 dark:text-surface-300">
                                        Deleted
                                    </dt>
                                    <dd className="mt-1 text-sm tabular-nums">
                                        {formatDateTime(category.data.deleted_at) || '—'}
                                    </dd>
                                </div>
                            ) : null}
                        </dl>
                    </CardContent>
                </Card>
            </div>

            <CrudDialog
                open={deleteOpen}
                onOpenChange={(open) => {
                    if (!open && !deletePending) {
                        setDeleteOpen(false);
                    }
                }}
                title={`Delete ${category.data.blog_category_name}?`}
                description="The category is soft-deleted and can be restored later. Public blog reads stop immediately."
                confirmLabel="Delete category"
                confirmVariant="destructive"
                loading={deletePending}
                error={deleteError}
                onConfirm={confirmDelete}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    {category.data.blog_category_slug}
                </p>
            </CrudDialog>
        </AppLayout>
    );
}

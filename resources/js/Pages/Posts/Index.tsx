import { Head, Link, router, usePage } from '@inertiajs/react';
import { Eye, Image as ImageIcon, Pencil, Plus, RotateCcw, Sparkles, Trash2 } from 'lucide-react';
import { useState } from 'react';
import {
    CrudDialog,
    CrudFilters,
    DataTableKit,
    DataTableRowActions,
    type CrudFilterDef,
    type DataTableRowAction,
    type SimpleColumn,
} from '@/Components/DataTable';
import { Button } from '@/Components/ui/button';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { useCrudTable } from '@/lib/crud-table';
import { formatDateTime } from '@/lib/date';
import { httpErrorCopy, NETWORK_ERROR_COPY } from '@/lib/inertia-errors';
import { tableErrorFrom } from '@/lib/table';
import { postStatusOptions } from '@/Modules/Post/schemas/post';
import PostStatusTag from './components/PostStatusTag';

type Post = Modules.Post.Application.DTOs.PostListData;
type CategoryOption = Modules.Post.Application.DTOs.PostCategoryData;

type PostsIndexProps = {
    posts: Modules.Post.Application.DTOs.PostCollectionData;
    filters: Modules.Post.Application.DTOs.PostFilterData;
    categoryOptions: CategoryOption[];
    canCreate: boolean;
    canView: boolean;
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
    canBulkDelete: boolean;
    canBulkRestore: boolean;
    errors?: Record<string, string>;
};

const columns: SimpleColumn<Post>[] = [
    {
        accessorKey: 'title',
        header: 'Post',
        hidable: false,
        sortKey: 'post_title',
        className: 'min-w-64',
        cell: ({ row }): React.ReactNode => (
            <div className="flex min-w-0 items-center gap-3">
                <div className="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-aq-shell-line bg-surface-100 dark:bg-surface-800">
                    {row.cover_image_url ? (
                        <img
                            src={row.cover_image_url}
                            alt=""
                            width={48}
                            height={48}
                            loading="lazy"
                            decoding="async"
                            className="size-full object-cover"
                        />
                    ) : (
                        <ImageIcon
                            className="size-5 text-surface-400 dark:text-surface-500"
                            aria-hidden="true"
                        />
                    )}
                </div>
                <div className="flex min-w-0 flex-col gap-1">
                    <span className="truncate font-medium text-surface-900 dark:text-surface-0">
                        {row.title}
                    </span>
                    <span className="flex items-center gap-2">
                        <span className="truncate font-mono text-[11px] text-surface-500 dark:text-surface-400">
                            {row.slug}
                        </span>
                        {row.is_ai_generated ? (
                            <Tag variant="default" className="shrink-0 px-1.5 py-0 text-[10px]">
                                <Sparkles className="mr-1 size-2.5" aria-hidden="true" />
                                AI
                            </Tag>
                        ) : null}
                    </span>
                </div>
            </div>
        ),
    },
    {
        accessorKey: 'category',
        header: 'Category',
        sortable: false,
        hideBelow: 'md',
        cell: ({ row }): React.ReactNode => (
            <span className="whitespace-nowrap text-surface-600 dark:text-surface-300">
                {row.category.name}
            </span>
        ),
    },
    {
        accessorKey: 'status',
        header: 'Status',
        sortKey: 'post_status',
        className: 'whitespace-nowrap',
        cell: ({ row }): React.ReactNode => (
            <PostStatusTag status={row.status} deleted={row.is_deleted} />
        ),
    },
    {
        accessorKey: 'published_at',
        header: 'Published',
        sortKey: 'published_at',
        align: 'right',
        hideBelow: 'lg',
        className: 'whitespace-nowrap tabular-nums text-surface-600 dark:text-surface-300',
        cell: ({ row }): React.ReactNode => formatDateTime(row.published_at) || '—',
    },
    {
        accessorKey: 'scheduled_at',
        header: 'Scheduled',
        sortable: false,
        align: 'right',
        hideBelow: 'xl',
        className: 'whitespace-nowrap tabular-nums text-surface-600 dark:text-surface-300',
        cell: ({ row }): React.ReactNode => formatDateTime(row.scheduled_at) || '—',
    },
    {
        accessorKey: 'seo_score',
        header: 'SEO',
        sortKey: 'seo_score',
        sortable: true,
        align: 'right',
        width: 'w-20',
        className: 'tabular-nums text-surface-600 dark:text-surface-300',
        cell: ({ row }): React.ReactNode => row.seo_score ?? '—',
    },
    {
        accessorKey: 'author_name',
        header: 'Author',
        sortable: false,
        hideBelow: 'xl',
        className: 'max-w-40 text-surface-600 dark:text-surface-300',
        cell: ({ row }): React.ReactNode => (
            <span className="block truncate" title={row.author_name ?? ''}>
                {row.author_name ?? '—'}
            </span>
        ),
    },
];

function postFilterDefs(categoryOptions: CategoryOption[]): CrudFilterDef[] {
    return [
        {
            key: 'status',
            label: 'Status',
            type: 'select',
            placeholder: 'Any status',
            options: postStatusOptions.map((option) => ({
                value: option.value,
                label: option.label,
            })),
        },
        {
            key: 'category_uuid',
            label: 'Category',
            type: 'select',
            placeholder: 'Any category',
            options: categoryOptions.map((category) => ({
                value: category.uuid,
                label: category.name,
            })),
        },
        {
            key: 'trashed',
            label: 'Records',
            type: 'select',
            placeholder: 'Active only',
            options: [{ value: '1', label: 'Deleted only' }],
        },
        {
            key: 'created',
            label: 'Created (UTC)',
            type: 'date-range',
            fromKey: 'date_from',
            toKey: 'date_to',
            // The server applies the window to UTC days (`config('app.timezone')`).
            // Presets must count those days, not the viewer's calendar day.
            timeZone: 'UTC',
        },
    ];
}

export default function PostsIndex() {
    const page = usePage<PostsIndexProps>();
    const {
        posts,
        filters,
        categoryOptions,
        canCreate,
        canView,
        canUpdate,
        canDelete,
        canRestore,
        canBulkDelete,
        canBulkRestore,
    } = page.props;
    const [pendingDelete, setPendingDelete] = useState<Post | null>(null);
    const [deletePending, setDeletePending] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const [restorePending, setRestorePending] = useState<string | null>(null);
    const [bulkPending, setBulkPending] = useState(false);
    const [bulkError, setBulkError] = useState<string | null>(null);

    const table = useCrudTable({
        endpoint: '/posts',
        defaults: {
            perPage: posts.meta.per_page,
            sort: {
                field: filters.sort_field,
                order: filters.sort_order === 1 ? 1 : -1,
            },
        },
    });
    const tableValidationError =
        tableErrorFrom(page.props.errors) ?? Object.values(page.props.errors ?? {})[0] ?? null;

    /*
     * The actions column is only a column when there is something in it. A
     * signed-in user without any row capability used to get an empty header
     * announced as "Actions" and a 4rem gutter per row.
     */
    const hasRowActions = canView || canUpdate || canDelete || canRestore;

    /*
     * `table.pending` is the URL-owned visit (filter/search/page/sort) and it is
     * the only state that may replace rows with skeletons. Row and bulk
     * mutations keep the rows on screen and mark the table busy instead.
     */
    const mutationPending = deletePending || restorePending !== null || bulkPending;

    const reportFailure = (errors: Record<string, string>): void => {
        setBulkError(Object.values(errors)[0] ?? 'The action could not be completed. Try again.');
    };

    const reportHttpFailure = (response: { status: number }): false => {
        setBulkError(httpErrorCopy(response.status));

        return false;
    };

    const reportNetworkFailure = (): false => {
        setBulkError(NETWORK_ERROR_COPY);

        return false;
    };

    const confirmDelete = (): void => {
        if (pendingDelete === null || deletePending) {
            return;
        }

        setDeletePending(true);
        setDeleteError(null);
        router.delete(`/posts/${pendingDelete.uuid}`, {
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
            onSuccess: () => {
                setPendingDelete(null);
                setDeletePending(false);
            },
            onFinish: () => setDeletePending(false),
        });
    };

    const bulkDelete = (rows: Post[]): void => {
        setBulkError(null);
        setBulkPending(true);
        router.post(
            '/posts/bulk-delete',
            { uuids: rows.map((row) => row.uuid) },
            {
                preserveScroll: true,
                onError: reportFailure,
                onHttpException: reportHttpFailure,
                onNetworkError: reportNetworkFailure,
                onFinish: () => setBulkPending(false),
            },
        );
    };

    const bulkRestore = (rows: Post[]): void => {
        setBulkError(null);
        setBulkPending(true);
        router.post(
            '/posts/bulk-restore',
            { uuids: rows.map((row) => row.uuid) },
            {
                preserveScroll: true,
                onError: reportFailure,
                onHttpException: reportHttpFailure,
                onNetworkError: reportNetworkFailure,
                onFinish: () => setBulkPending(false),
            },
        );
    };

    const restore = (row: Post): void => {
        if (restorePending !== null) {
            return;
        }

        setRestorePending(row.uuid);
        setBulkError(null);
        router.patch(
            `/posts/${row.uuid}/restore`,
            {},
            {
                preserveScroll: true,
                onError: reportFailure,
                onHttpException: reportHttpFailure,
                onNetworkError: reportNetworkFailure,
                onFinish: () => setRestorePending(null),
            },
        );
    };

    return (
        <AppLayout
            title="Posts"
            subtitle="Draft, schedule and publish blog content. Newest posts appear first by default."
            actions={
                canCreate ? (
                    <Button
                        render={<Link href="/posts/create" />}
                        nativeButton={false}
                        size="header"
                    >
                        <Plus className="size-4" aria-hidden="true" />
                        New post
                    </Button>
                ) : undefined
            }
        >
            <Head title="Posts" />

            <div className="flex flex-col gap-4">
                <DataTableKit
                    {...table.kitProps}
                    page={posts.meta.current_page}
                    perPage={posts.meta.per_page}
                    columns={columns}
                    data={posts.data}
                    total={posts.meta.total}
                    loading={table.pending}
                    busy={mutationPending}
                    title="All posts"
                    description={
                        filters.trashed
                            ? 'Deleted posts only. Restore a post to return it to the active list.'
                            : 'Draft, schedule and publish blog content. Newest posts appear first by default.'
                    }
                    searchPlaceholder="Search posts…"
                    rowState={(row) => (row.is_deleted ? 'deleted' : 'default')}
                    rowActions={
                        hasRowActions
                            ? (row) => {
                                  const actions: DataTableRowAction[] = [];

                                  if (canView) {
                                      actions.push({
                                          label: 'Preview',
                                          icon: <Eye className="size-4" aria-hidden="true" />,
                                          href: `/posts/${row.uuid}`,
                                      });
                                  }

                                  if (canUpdate && !row.is_deleted) {
                                      actions.push({
                                          label: 'Edit',
                                          icon: <Pencil className="size-4" aria-hidden="true" />,
                                          href: `/posts/${row.uuid}/edit`,
                                      });
                                  }

                                  if (canRestore && row.is_deleted) {
                                      actions.push({
                                          label: 'Restore',
                                          icon: <RotateCcw className="size-4" aria-hidden="true" />,
                                          onClick: () => restore(row),
                                      });
                                  }

                                  if (canDelete && !row.is_deleted) {
                                      actions.push({
                                          label: 'Delete',
                                          icon: <Trash2 className="size-4" aria-hidden="true" />,
                                          destructive: true,
                                          onClick: () => {
                                              setBulkError(null);
                                              setDeleteError(null);
                                              setPendingDelete(row);
                                          },
                                      });
                                  }

                                  return (
                                      <DataTableRowActions
                                          label={`Actions for ${row.title}`}
                                          actions={actions}
                                      />
                                  );
                              }
                            : undefined
                    }
                    filterCount={table.activeFilterCount}
                    hasActiveFilters={table.hasActiveFilters}
                    filters={
                        <CrudFilters
                            defs={postFilterDefs(categoryOptions)}
                            state={table.state}
                            onChange={table.setFilters}
                            disabled={table.pending}
                        />
                    }
                    onResetFilters={table.reset}
                    selectionLabel={(row) => row.title}
                    onBulkDelete={canBulkDelete ? bulkDelete : undefined}
                    onBulkRestore={canBulkRestore ? bulkRestore : undefined}
                    deleteDescription="Selected posts are soft-deleted and can be restored later."
                    error={table.error}
                    actionError={bulkError ?? tableValidationError}
                    onRetry={() => router.reload()}
                    emptyTitle={
                        table.hasActiveFilters ? 'No posts match your filters' : 'No posts yet'
                    }
                    emptyDescription={
                        table.hasActiveFilters
                            ? 'Try another search, remove a filter, or create a new post.'
                            : canCreate
                              ? 'Create the first post to start building the public blog.'
                              : 'No posts have been created yet.'
                    }
                    emptyAction={
                        table.hasActiveFilters ? (
                            <Button variant="outline" size="lg" onClick={table.reset}>
                                Clear all filters
                            </Button>
                        ) : null
                    }
                />
            </div>

            <CrudDialog
                open={pendingDelete !== null}
                onOpenChange={(open) => {
                    if (!open && !deletePending) {
                        setPendingDelete(null);
                    }
                }}
                title={`Delete ${pendingDelete?.title ?? 'post'}?`}
                description="The post is soft-deleted and can be restored later. Public blog reads stop immediately."
                confirmLabel="Delete post"
                confirmVariant="destructive"
                loading={deletePending}
                error={deleteError}
                onConfirm={confirmDelete}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    {pendingDelete?.slug}
                </p>
            </CrudDialog>
        </AppLayout>
    );
}

import { Head, Link, router, usePage } from '@inertiajs/react';
import { Eye, Pencil, Plus, RotateCcw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import {
    CrudDialog,
    CrudFilters,
    DataTableKit,
    DataTableRowActions,
    type CrudFilterDef,
    type DataTableRowAction,
    type ExportFormat,
    type SimpleColumn,
} from '@/Components/DataTable';
import { Button } from '@/Components/ui/button';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { useCrudTable } from '@/lib/crud-table';
import { formatDateTime } from '@/lib/date';
import { httpErrorCopy, NETWORK_ERROR_COPY } from '@/lib/inertia-errors';
import { tableDefaultsFrom, tableErrorFrom } from '@/lib/table';

type BlogCategory = Modules.Blog.Data.BlogCategoryData;

type BlogCategoriesIndexProps = {
    categories: Modules.Blog.Data.BlogCategoryCollectionData;
    filters: Modules.Blog.Data.BlogCategoryFilterData;
    canCreate: boolean;
    canView: boolean;
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
    canBulkDelete: boolean;
    canBulkRestore: boolean;
    canExport: boolean;
    /** Inertia's shared validation bag for a malformed table URL. */
    errors?: Record<string, string>;
};

const columns: SimpleColumn<BlogCategory>[] = [
    {
        accessorKey: 'blog_category_name',
        header: 'Name',
        hidable: false,
        className: 'min-w-48',
        cell: ({ row }): React.ReactNode => (
            <span className="flex min-w-0 items-center gap-3">
                {row.image_url ? (
                    <img
                        src={row.image_url}
                        alt=""
                        className="size-10 shrink-0 rounded-md object-cover"
                    />
                ) : null}
                <span className="flex min-w-0 flex-col">
                    <span className="truncate font-medium text-surface-900 dark:text-surface-0">
                        {row.blog_category_name}
                    </span>
                    {row.deleted_at !== null ? <Tag variant="destructive">Deleted</Tag> : null}
                </span>
            </span>
        ),
    },
    {
        accessorKey: 'blog_category_slug',
        header: 'Slug',
        className: 'max-w-56 text-surface-600 dark:text-surface-300',
        hideBelow: 'sm',
        cell: ({ row }): React.ReactNode => (
            <span className="block truncate font-mono text-xs" title={row.blog_category_slug}>
                {row.blog_category_slug}
            </span>
        ),
    },
    {
        accessorKey: 'status',
        header: 'Status',
        className: 'whitespace-nowrap',
        cell: ({ row }): React.ReactNode => (
            <Tag variant={row.status === 'active' ? 'success' : 'warning'}>
                {row.status === 'active' ? 'Active' : 'Suspended'}
            </Tag>
        ),
    },
    {
        /*
         * The `posts.category_id → blog_categories.id` relationship, surfaced
         * where it is useful. Counted by the list query (`withCount`), never in
         * the browser, and not sortable because the server allowlist does not
         * accept it.
         */
        accessorKey: 'posts_count',
        header: 'Posts',
        sortable: false,
        align: 'right',
        width: 'w-20',
        className: 'tabular-nums text-surface-600 dark:text-surface-300',
        cell: ({ row }): React.ReactNode => row.posts_count,
    },
    {
        accessorKey: 'blog_category_description',
        header: 'Description',
        sortable: false,
        className: 'max-w-72 text-surface-600 dark:text-surface-300',
        hideBelow: 'lg',
        cell: ({ row }): React.ReactNode => (
            <span className="block truncate" title={row.blog_category_description ?? ''}>
                {row.blog_category_description ?? '—'}
            </span>
        ),
    },
    {
        accessorKey: 'created_by',
        header: 'Created by',
        sortable: false,
        className: 'max-w-40 text-surface-600 dark:text-surface-300',
        hideBelow: 'xl',
        cell: ({ row }): React.ReactNode => row.created_by ?? '—',
    },
    {
        /*
         * The default sort lives here. Hiding it below `xl` left small and
         * mid-size screens sorted by a column with no header, no direction
         * chevron and no `aria-sort` — the table looked arbitrarily ordered.
         * The kit already scrolls horizontally inside its own region, so
         * visibility wins over the saved width.
         */
        accessorKey: 'created_at',
        header: 'Created',
        align: 'right',
        width: 'w-38',
        className: 'whitespace-nowrap tabular-nums text-surface-600 dark:text-surface-300',
        cell: ({ row }): React.ReactNode => formatDateTime(row.created_at) || '—',
    },
];

const filterDefs: CrudFilterDef[] = [
    {
        key: 'status',
        label: 'Status',
        type: 'select',
        placeholder: 'Any status',
        options: [
            { value: 'active', label: 'Active' },
            { value: 'suspended', label: 'Suspended' },
        ],
    },
    {
        key: 'trashed',
        label: 'Records',
        type: 'select',
        placeholder: 'Active only',
        options: [{ value: '1', label: 'Deleted only' }],
    },
];

export default function BlogCategoriesIndex() {
    const page = usePage<BlogCategoriesIndexProps>();
    const {
        categories,
        filters,
        canCreate,
        canView,
        canUpdate,
        canDelete,
        canRestore,
        canBulkDelete,
        canBulkRestore,
        canExport,
    } = page.props;
    const [pendingDelete, setPendingDelete] = useState<BlogCategory | null>(null);
    const [deletePending, setDeletePending] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const [restorePending, setRestorePending] = useState<string | null>(null);
    const [bulkPending, setBulkPending] = useState(false);
    const [bulkError, setBulkError] = useState<string | null>(null);

    const table = useCrudTable({
        endpoint: '/blog-categories',
        /* The server echoes the defaults it actually applied; follow them. */
        defaults: tableDefaultsFrom(filters),
    });
    /*
     * A malformed filter/sort in a pasted or stale URL makes the server
     * redirect back with a shared error bag. Without this the table silently
     * re-renders the previous rows as if the request had succeeded.
     */
    const tableValidationError = tableErrorFrom(page.props.errors);

    /*
     * `table.pending` is the URL-owned visit (filter/search/page/sort); only it
     * may replace rows with skeletons. Row and bulk mutations mark the table
     * busy so the rows the user acted on stay on screen.
     */
    const navigationPending = table.pending;
    const mutationPending = deletePending || restorePending !== null || bulkPending;

    const exportFormats: ExportFormat[] = canExport ? ['csv', 'xlsx'] : [];

    const reportFailure = (errors: Record<string, string>): void => {
        setBulkError(Object.values(errors)[0] ?? 'The action could not be completed. Try again.');
    };

    /*
     * A write that fails after the 422 path (permission revoked, row already
     * removed, session or server failure) fires `onHttpException` /
     * `onNetworkError`, never `onError`. Returning `false` cancels Inertia's
     * generic error dialog so this page can show the record-scoped message.
     */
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
        router.delete(`/blog-categories/${pendingDelete.uuid}`, {
            preserveScroll: true,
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
                setPendingDelete(null);
                setDeletePending(false);
            },
            onFinish: () => setDeletePending(false),
        });
    };

    const bulkDelete = (rows: BlogCategory[]): void => {
        setBulkError(null);
        setBulkPending(true);
        router.post(
            '/blog-categories/bulk-delete',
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

    const bulkRestore = (rows: BlogCategory[]): void => {
        setBulkError(null);
        setBulkPending(true);
        router.post(
            '/blog-categories/bulk-restore',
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

    const restore = (row: BlogCategory): void => {
        if (restorePending !== null) {
            return;
        }

        setRestorePending(row.uuid);
        setBulkError(null);
        router.patch(
            `/blog-categories/${row.uuid}/restore`,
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
        <AppLayout title="Blog categories">
            <Head title="Blog categories" />

            <div className="flex flex-col gap-4">
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    {categories.total}{' '}
                    {categories.total === 1 ? 'category matches' : 'categories match'} the current
                    view.{' '}
                    {filters.trashed
                        ? 'Showing deleted records only.'
                        : 'Deleted records are excluded.'}
                </p>

                <DataTableKit
                    {...table.kitProps}
                    page={categories.current_page}
                    perPage={categories.per_page}
                    columns={columns}
                    data={categories.data}
                    total={categories.total}
                    loading={navigationPending}
                    busy={mutationPending}
                    title="All blog categories"
                    description="Organize public blog content and control which categories are visible."
                    searchPlaceholder="Search categories…"
                    rowState={(row) => (row.deleted_at !== null ? 'deleted' : 'default')}
                    rowActions={(row) => {
                        const actions: DataTableRowAction[] = [];

                        if (canView) {
                            actions.push({
                                label: 'View',
                                icon: <Eye className="size-4" aria-hidden="true" />,
                                href: `/blog-categories/${row.uuid}`,
                            });
                        }

                        if (canUpdate && row.deleted_at === null) {
                            actions.push({
                                label: 'Edit',
                                icon: <Pencil className="size-4" aria-hidden="true" />,
                                href: `/blog-categories/${row.uuid}/edit`,
                            });
                        }

                        if (canRestore && row.deleted_at !== null) {
                            actions.push({
                                label: 'Restore',
                                icon: <RotateCcw className="size-4" aria-hidden="true" />,
                                onClick: () => restore(row),
                            });
                        }

                        if (canDelete && row.deleted_at === null) {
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
                                label={`Actions for ${row.blog_category_name}`}
                                actions={actions}
                            />
                        );
                    }}
                    filterCount={table.activeFilterCount}
                    hasActiveFilters={table.hasActiveFilters}
                    filters={
                        <CrudFilters
                            defs={filterDefs}
                            state={table.state}
                            onChange={table.setFilters}
                            disabled={navigationPending}
                        />
                    }
                    onResetFilters={table.reset}
                    exportFormats={exportFormats}
                    exportHref={canExport ? table.exportUrl : undefined}
                    selectionLabel={(row) => row.blog_category_name}
                    onBulkDelete={canBulkDelete ? bulkDelete : undefined}
                    onBulkRestore={canBulkRestore ? bulkRestore : undefined}
                    deleteDescription="Selected categories are soft-deleted and can be restored later."
                    error={table.error}
                    actionError={bulkError ?? tableValidationError}
                    onRetry={() => router.reload()}
                    emptyTitle={
                        table.hasActiveFilters
                            ? 'No blog categories match your filters'
                            : 'No blog categories yet'
                    }
                    emptyDescription={
                        table.hasActiveFilters
                            ? 'Try another search, remove a filter, or create the first category.'
                            : 'Create the first category to organize public blog content.'
                    }
                    emptyAction={
                        table.hasActiveFilters ? (
                            <Button variant="outline" size="lg" onClick={table.reset}>
                                Clear all filters
                            </Button>
                        ) : null
                    }
                    actions={
                        canCreate ? (
                            <Button
                                render={<Link href="/blog-categories/create" />}
                                nativeButton={false}
                                className="h-9"
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                Add category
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
                title={`Delete ${pendingDelete?.blog_category_name ?? 'category'}?`}
                description="The category is soft-deleted and can be restored later. Public blog reads stop immediately."
                confirmLabel="Delete category"
                confirmVariant="destructive"
                loading={deletePending}
                error={deleteError}
                onConfirm={confirmDelete}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    {pendingDelete?.blog_category_slug}
                </p>
            </CrudDialog>
        </AppLayout>
    );
}

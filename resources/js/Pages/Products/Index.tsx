import { Head, Link, router, usePage } from '@inertiajs/react';
import { Eye, Pencil, Plus, RotateCcw, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    CrudDialog,
    CrudFilters,
    DataTableKit,
    DataTableRowActions,
    type CrudFilterDef,
    type DataTableRowAction,
    type SimpleColumn,
} from '@/Components/DataTable';
import NotSet from '@/Components/NotSet';
import { Button } from '@/Components/ui/button';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { useCrudTable } from '@/lib/crud-table';
import { formatDateTime } from '@/lib/date';
import { interruptibleWriteHandlers } from '@/lib/inertia-errors';
import { tableDefaultsFrom, tableErrorFrom } from '@/lib/table';
import Price from '@/Modules/Products/components/Price';

type Product = Modules.Products.Data.ProductData;

interface Props {
    products: Modules.Products.Data.ProductCollectionData;
    filters: Modules.Products.Data.ProductFilterData;
    categories: Shared.Application.DTOs.SelectOptionData[];
    canCreate: boolean;
    canView: boolean;
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
    canBulkDelete: boolean;
    canBulkRestore: boolean;
}

const MUTED = 'text-surface-600 dark:text-surface-300';

const NAME_LINK =
    'rounded-sm font-medium text-surface-900 underline-offset-2 transition-colors duration-150 hover:text-aq-accent hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:text-surface-0';

/** Names wrap instead of truncating: price list entries differ at the end. */
const columnsFor = (canView: boolean): SimpleColumn<Product>[] => [
    {
        accessorKey: 'product_name',
        header: 'Product',
        hidable: false,
        className: 'min-w-56 break-words',
        cell: ({ row }) => (
            <span className="flex flex-col items-start gap-1">
                {canView ? (
                    <Link href={`/products/${row.uuid}`} className={NAME_LINK}>
                        {row.product_name}
                    </Link>
                ) : (
                    <span className="font-medium text-surface-900 dark:text-surface-0">
                        {row.product_name}
                    </span>
                )}
                {row.deleted_at !== null ? <Tag variant="destructive">Deleted</Tag> : null}
            </span>
        ),
    },
    {
        accessorKey: 'category_name',
        header: 'Category',
        sortKey: 'category',
        className: MUTED,
    },
    {
        accessorKey: 'price',
        header: 'Price',
        align: 'right',
        className: 'whitespace-nowrap tabular-nums',
        cell: ({ row }) => <Price value={row.price} />,
    },
    {
        accessorKey: 'unit',
        header: 'Unit',
        className: MUTED,
        cell: ({ row }) => row.unit ?? <NotSet />,
    },
    {
        accessorKey: 'created_at',
        header: 'Created',
        align: 'right',
        width: 'w-38',
        hideBelow: 'lg',
        className: `whitespace-nowrap tabular-nums ${MUTED}`,
        cell: ({ row }) => formatDateTime(row.created_at) || <NotSet />,
    },
];

export default function ProductsIndex({
    products,
    filters,
    categories,
    canCreate,
    canView,
    canUpdate,
    canDelete,
    canRestore,
    canBulkDelete,
    canBulkRestore,
}: Props) {
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const table = useCrudTable({ endpoint: '/products', defaults: tableDefaultsFrom(filters) });
    const [pendingDelete, setPendingDelete] = useState<Product | null>(null);
    const [deletePending, setDeletePending] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const [writePending, setWritePending] = useState(false);
    const [writeError, setWriteError] = useState<string | null>(null);
    /*
     * A deleted or restored row takes its trigger with it, which would leave
     * focus on `<body>`. The result summary is the stable place to land.
     */
    const [rowRemoved, setRowRemoved] = useState(false);
    const summaryRef = useRef<HTMLParagraphElement>(null);

    const columns = columnsFor(canView);
    const filterDefs: CrudFilterDef[] = [
        {
            key: 'category',
            label: 'Category',
            type: 'select',
            placeholder: 'All categories',
            options: categories,
        },
        {
            key: 'trashed',
            label: 'Records',
            type: 'select',
            placeholder: 'Active only',
            options: [{ value: '1', label: 'Deleted only' }],
        },
    ];

    const writeOptions = () => ({
        preserveScroll: true,
        ...interruptibleWriteHandlers(setWriteError),
        onSuccess: () => summaryRef.current?.focus(),
        onFinish: () => setWritePending(false),
    });

    const startWrite = (): boolean => {
        if (writePending) {
            return false;
        }

        setWriteError(null);
        setWritePending(true);

        return true;
    };

    const bulk = (action: 'bulk-delete' | 'bulk-restore', rows: Product[]): void => {
        if (startWrite()) {
            router.post(
                `/products/${action}`,
                { uuids: rows.map((row) => row.uuid) },
                writeOptions(),
            );
        }
    };

    const restore = (row: Product): void => {
        if (startWrite()) {
            router.patch(`/products/${row.uuid}/restore`, {}, writeOptions());
        }
    };

    const askDelete = (row: Product): void => {
        setWriteError(null);
        setDeleteError(null);
        setRowRemoved(false);
        setPendingDelete(row);
    };

    const confirmDelete = (): void => {
        if (pendingDelete === null || deletePending) {
            return;
        }

        setDeletePending(true);
        setDeleteError(null);
        router.delete(`/products/${pendingDelete.uuid}`, {
            preserveScroll: true,
            ...interruptibleWriteHandlers(
                setDeleteError,
                'The product could not be deleted. Try again.',
            ),
            onSuccess: () => {
                setRowRemoved(true);
                setPendingDelete(null);
            },
            onFinish: () => setDeletePending(false),
        });
    };

    const rowActions = (row: Product): React.ReactNode => {
        const actions: DataTableRowAction[] = [];
        const deleted = row.deleted_at !== null;

        if (canView) {
            actions.push({
                label: 'View',
                icon: <Eye className="size-4" aria-hidden="true" />,
                href: `/products/${row.uuid}`,
            });
        }

        if (canUpdate && !deleted) {
            actions.push({
                label: 'Edit',
                icon: <Pencil className="size-4" aria-hidden="true" />,
                href: `/products/${row.uuid}/edit`,
            });
        }

        if (canRestore && deleted) {
            actions.push({
                label: 'Restore',
                icon: <RotateCcw className="size-4" aria-hidden="true" />,
                onClick: () => restore(row),
            });
        }

        if (canDelete && !deleted) {
            actions.push({
                label: 'Delete',
                icon: <Trash2 className="size-4" aria-hidden="true" />,
                destructive: true,
                onClick: () => askDelete(row),
            });
        }

        return <DataTableRowActions label={`Actions for ${row.product_name}`} actions={actions} />;
    };

    return (
        <AppLayout title="Products">
            <Head title="Products" />

            <div className="flex flex-col gap-4">
                <p
                    ref={summaryRef}
                    role="status"
                    tabIndex={-1}
                    className={`rounded-sm text-sm transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none ${MUTED}`}
                >
                    {products.total} {products.total === 1 ? 'product matches' : 'products match'}{' '}
                    the current view.{' '}
                    {filters.trashed
                        ? 'Showing deleted products only.'
                        : 'Deleted products are excluded.'}
                </p>

                <DataTableKit
                    {...table.kitProps}
                    page={products.current_page}
                    perPage={products.per_page}
                    columns={columns}
                    data={products.data}
                    total={products.total}
                    loading={table.pending}
                    busy={deletePending || writePending}
                    title="All products"
                    description="Price list used on estimates."
                    searchPlaceholder="Search products…"
                    rowState={(row) => (row.deleted_at !== null ? 'deleted' : 'default')}
                    rowActions={rowActions}
                    filterCount={table.activeFilterCount}
                    hasActiveFilters={table.hasActiveFilters}
                    filters={
                        <CrudFilters
                            defs={filterDefs}
                            state={table.state}
                            onChange={table.setFilters}
                            disabled={table.pending}
                        />
                    }
                    onResetFilters={table.reset}
                    exportFormats={[]}
                    selectionLabel={(row) => row.product_name}
                    onBulkDelete={canBulkDelete ? (rows) => bulk('bulk-delete', rows) : undefined}
                    onBulkRestore={
                        canBulkRestore ? (rows) => bulk('bulk-restore', rows) : undefined
                    }
                    deleteDescription="Selected products are soft-deleted and can be restored later."
                    error={table.error}
                    // `category` is this screen's own filter key; the shared list does not know it.
                    actionError={
                        writeError ??
                        tableErrorFrom(errors) ??
                        errors?.category ??
                        errors?.trashed ??
                        null
                    }
                    onRetry={() => router.reload()}
                    emptyTitle={
                        table.hasActiveFilters
                            ? 'No products match your filters'
                            : 'No products yet'
                    }
                    emptyDescription={
                        table.hasActiveFilters
                            ? 'Try another search or remove a filter.'
                            : 'Create the first product.'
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
                                render={<Link href="/products/create" />}
                                nativeButton={false}
                                className="h-9"
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                Add product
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
                title="Delete product?"
                description="The product is soft-deleted and can be restored later."
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={deletePending}
                // A second write would cancel the one still in flight.
                confirmDisabled={writePending}
                error={deleteError}
                finalFocus={rowRemoved ? summaryRef : undefined}
                onConfirm={confirmDelete}
            >
                <p className={`text-sm ${MUTED}`}>{pendingDelete?.product_name}</p>
            </CrudDialog>
        </AppLayout>
    );
}

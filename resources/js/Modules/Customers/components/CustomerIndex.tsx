import { Link, router, usePage } from '@inertiajs/react';
import { Eye, Pencil, Plus, RotateCcw, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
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
import NotSet from '@/Components/NotSet';
import { Button } from '@/Components/ui/button';
import { Tag } from '@/Components/ui/tag';
import { useCrudTable } from '@/lib/crud-table';
import { formatDateTime } from '@/lib/date';
import { formatPhoneDisplay } from '@/lib/phone';
import { tableDefaultsFrom, tableErrorFrom, withViewerTimeZone } from '@/lib/table';
import {
    ADDED_RANGE_KEYS,
    customerUrl,
    CUSTOMERS,
    EXPORT_FORMATS,
    initialsOf,
    isDeleted,
    mailtoHref,
    type Customer,
} from '../definitions';
import { useRecordWrites } from '../hooks/useRecordWrites';

export interface CustomerIndexProps {
    customers: Modules.Customers.Data.CustomerCollectionData;
    filters: Modules.Customers.Data.CustomerFilterData;
    canCreate: boolean;
    canView: boolean;
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
    canBulkDelete: boolean;
    canBulkRestore: boolean;
    canExport: boolean;
}

const MUTED = 'text-surface-600 dark:text-surface-300';

const NAME_LINK =
    'rounded-sm font-medium text-surface-900 underline-offset-2 transition-colors duration-150 hover:text-aq-accent hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:text-surface-0';

const CONTACT_LINK =
    'rounded-sm underline-offset-2 transition-colors duration-150 hover:text-aq-accent hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none';

/** Module-level on purpose: the table treats columns as a model input. */
const FILTERS: CrudFilterDef[] = [
    {
        key: 'created',
        label: 'Added',
        type: 'date-range',
        fromKey: 'created_from',
        toKey: 'created_to',
    },
    {
        key: 'trashed',
        label: 'Records',
        type: 'select',
        placeholder: 'Active only',
        options: [{ value: '1', label: 'Deleted only' }],
    },
];

const FILTER_KEYS = ['created_from', 'created_to', 'trashed', 'uuids'];

function Phone({ value }: { value: string | null }) {
    if (value === null || value === '') {
        return <NotSet />;
    }

    return (
        <a href={`tel:${value}`} className={CONTACT_LINK}>
            {formatPhoneDisplay(value, 'US')}
        </a>
    );
}

function columnsFor(canView: boolean): SimpleColumn<Customer>[] {
    return [
        {
            accessorKey: 'full_name',
            header: 'Customer',
            sortKey: 'last_name',
            hidable: false,
            className: 'min-w-56',
            cell: ({ row }) => (
                <span className="flex min-w-0 items-center gap-3">
                    <span
                        aria-hidden="true"
                        className="grid size-9 shrink-0 place-items-center rounded-full bg-aq-accent/10 text-xs font-semibold text-aq-accent"
                    >
                        {initialsOf(row.full_name)}
                    </span>
                    <span className="flex min-w-0 flex-col">
                        <span className="flex min-w-0 flex-wrap items-center gap-2">
                            {canView ? (
                                <Link href={customerUrl(row.uuid)} className={NAME_LINK}>
                                    {row.full_name}
                                </Link>
                            ) : (
                                <span className="font-medium text-surface-900 dark:text-surface-0">
                                    {row.full_name}
                                </span>
                            )}
                            {isDeleted(row) ? <Tag variant="destructive">Deleted</Tag> : null}
                        </span>
                        {row.occupation === null || row.occupation === '' ? null : (
                            <span className={`truncate text-xs ${MUTED}`}>{row.occupation}</span>
                        )}
                    </span>
                </span>
            ),
        },
        {
            accessorKey: 'email',
            header: 'Email',
            hideBelow: 'sm',
            className: 'max-w-64 truncate',
            cell: ({ row }) => (
                <a href={mailtoHref(row.email)} className={CONTACT_LINK}>
                    {row.email}
                </a>
            ),
        },
        {
            accessorKey: 'cell_phone',
            header: 'Cell phone',
            sortable: false,
            hideBelow: 'md',
            className: 'whitespace-nowrap tabular-nums',
            cell: ({ row }) => <Phone value={row.cell_phone} />,
        },
        {
            accessorKey: 'properties_count',
            header: 'Properties',
            sortable: false,
            align: 'right',
            width: 'w-28',
            hideBelow: 'lg',
            className: `tabular-nums ${MUTED}`,
            cell: ({ row }) => row.properties_count ?? <NotSet />,
        },
        {
            accessorKey: 'created_at',
            header: 'Added',
            align: 'right',
            width: 'w-38',
            hideBelow: 'xl',
            className: `whitespace-nowrap tabular-nums ${MUTED}`,
            cell: ({ row }) => formatDateTime(row.created_at) || <NotSet />,
        },
    ];
}

export default function CustomerIndex({
    customers,
    filters,
    canCreate,
    canView,
    canUpdate,
    canDelete,
    canRestore,
    canBulkDelete,
    canBulkRestore,
    canExport,
}: CustomerIndexProps) {
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const table = useCrudTable({
        endpoint: customerUrl(),
        defaults: tableDefaultsFrom(filters),
    });
    const writes = useRecordWrites(customerUrl, CUSTOMERS.singular);
    const [pendingDelete, setPendingDelete] = useState<Customer | null>(null);
    /*
     * A deleted or restored row takes its trigger with it, which would leave
     * focus on `<body>`. The result summary is the stable place to land.
     */
    const [rowRemoved, setRowRemoved] = useState(false);
    const summaryRef = useRef<HTMLParagraphElement>(null);

    // This screen's own filter keys: the shared `tableErrorFrom` list does not
    // know them, and a refused one must not pass off the previous rows.
    const filterError = FILTER_KEYS.map((key) => errors?.[key]).find(Boolean) ?? null;
    const exportFormats: ExportFormat[] = canExport ? [...EXPORT_FORMATS] : [];
    // A table visit would cancel a write in flight, so the controls wait for it.
    const writing = writes.deletePending || writes.writePending;
    const focusSummary = (): void => summaryRef.current?.focus();

    const askDelete = (row: Customer): void => {
        writes.clearErrors();
        setRowRemoved(false);
        setPendingDelete(row);
    };

    const confirmDelete = (): void => {
        if (pendingDelete === null) {
            return;
        }

        writes.remove(pendingDelete.uuid, () => {
            setRowRemoved(true);
            setPendingDelete(null);
        });
    };

    const rowActions = (row: Customer): React.ReactNode => {
        const actions: DataTableRowAction[] = [];
        const deleted = isDeleted(row);

        if (canView) {
            actions.push({
                label: 'View',
                icon: <Eye className="size-4" aria-hidden="true" />,
                href: customerUrl(row.uuid),
            });
        }

        if (canUpdate && !deleted) {
            actions.push({
                label: 'Edit',
                icon: <Pencil className="size-4" aria-hidden="true" />,
                href: customerUrl(row.uuid, '/edit'),
            });
        }

        if (canRestore && deleted) {
            actions.push({
                label: 'Restore',
                icon: <RotateCcw className="size-4" aria-hidden="true" />,
                onClick: () => writes.restore(row.uuid, focusSummary),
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

        return <DataTableRowActions label={`Actions for ${row.full_name}`} actions={actions} />;
    };

    return (
        <>
            <div className="flex flex-col gap-4">
                <p
                    ref={summaryRef}
                    role="status"
                    tabIndex={-1}
                    className={`rounded-sm text-sm transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none ${MUTED}`}
                >
                    {customers.total}{' '}
                    {customers.total === 1 ? 'customer matches' : 'customers match'} the current
                    view.{' '}
                    {filters.trashed
                        ? 'Showing deleted customers only.'
                        : 'Deleted customers are excluded.'}
                </p>

                <DataTableKit
                    {...table.kitProps}
                    page={customers.current_page}
                    perPage={customers.per_page}
                    columns={columnsFor(canView)}
                    data={customers.data}
                    total={customers.total}
                    loading={table.pending}
                    busy={writing}
                    title={CUSTOMERS.title}
                    description={CUSTOMERS.description}
                    searchPlaceholder="Search by name, email, phone or occupation…"
                    rowState={(row) => (isDeleted(row) ? 'deleted' : 'default')}
                    rowActions={rowActions}
                    filterCount={table.activeFilterCount}
                    hasActiveFilters={table.hasActiveFilters}
                    filters={
                        <CrudFilters
                            defs={FILTERS}
                            state={table.state}
                            onChange={(patch) =>
                                table.setFilters(
                                    withViewerTimeZone(
                                        table.state.filters,
                                        patch,
                                        ADDED_RANGE_KEYS,
                                    ),
                                )
                            }
                            disabled={table.pending || writing}
                        />
                    }
                    onResetFilters={table.reset}
                    exportFormats={exportFormats}
                    exportHref={canExport ? table.exportUrl : undefined}
                    selectionLabel={(row) => row.full_name}
                    onBulkDelete={
                        canBulkDelete
                            ? (rows) =>
                                  writes.bulk(
                                      'bulk-delete',
                                      rows.map((row) => row.uuid),
                                      focusSummary,
                                  )
                            : undefined
                    }
                    onBulkRestore={
                        canBulkRestore
                            ? (rows) =>
                                  writes.bulk(
                                      'bulk-restore',
                                      rows.map((row) => row.uuid),
                                      focusSummary,
                                  )
                            : undefined
                    }
                    deleteDescription="Selected customers are soft-deleted and can be restored later. A customer who is the last owner of a property stays until another owner is added."
                    error={table.error}
                    actionError={writes.writeError ?? tableErrorFrom(errors) ?? filterError}
                    onRetry={() => router.reload()}
                    emptyTitle={
                        table.hasActiveFilters
                            ? 'No customers match your filters'
                            : 'No customers yet'
                    }
                    emptyDescription={
                        table.hasActiveFilters
                            ? 'Try another search or remove a filter.'
                            : canCreate
                              ? 'Add the first customer to start linking properties to people.'
                              : 'Customers appear here once the office adds them.'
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
                                render={<Link href={customerUrl(undefined, '/create')} />}
                                nativeButton={false}
                                className="h-9"
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                New customer
                            </Button>
                        ) : null
                    }
                />
            </div>

            <CrudDialog
                open={pendingDelete !== null}
                onOpenChange={(open) => {
                    if (!open && !writes.deletePending) {
                        setPendingDelete(null);
                    }
                }}
                title={`Delete ${CUSTOMERS.singular}?`}
                description="The customer is soft-deleted and can be restored later. A customer who is the last owner of a property cannot be deleted."
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={writes.deletePending}
                // A second write would cancel the one still in flight.
                confirmDisabled={writes.writePending}
                error={writes.deleteError}
                finalFocus={rowRemoved ? summaryRef : undefined}
                onConfirm={confirmDelete}
            >
                <p className={`text-sm ${MUTED}`}>{pendingDelete?.full_name}</p>
            </CrudDialog>
        </>
    );
}

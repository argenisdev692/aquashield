import { Link, router, usePage } from '@inertiajs/react';
import { Eye, MapPin, Pencil, Plus, RotateCcw, Trash2 } from 'lucide-react';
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
import { tableDefaultsFrom, tableErrorFrom, withViewerTimeZone } from '@/lib/table';
import {
    ADDED_RANGE_KEYS,
    cityLine,
    EXPORT_FORMATS,
    isDeleted,
    propertyUrl,
    PROPERTIES,
    singleLineAddress,
    type Property,
} from '../definitions';
import { useRecordWrites } from '../hooks/useRecordWrites';

export interface PropertyIndexProps {
    properties: Modules.Customers.Data.PropertyCollectionData;
    filters: Modules.Customers.Data.PropertyFilterData;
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

const ADDRESS_LINK =
    'rounded-sm font-medium text-surface-900 underline-offset-2 transition-colors duration-150 hover:text-aq-accent hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:text-surface-0';

/** Module-level on purpose: the table treats columns as a model input. */
const FILTERS: CrudFilterDef[] = [
    { key: 'state', label: 'State', type: 'text', placeholder: 'For example TX' },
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

const FILTER_KEYS = [
    'state',
    'country',
    'customer',
    'created_from',
    'created_to',
    'trashed',
    'uuids',
];

function columnsFor(canView: boolean): SimpleColumn<Property>[] {
    return [
        {
            accessorKey: 'address',
            header: 'Address',
            hidable: false,
            className: 'min-w-60',
            cell: ({ row }) => (
                <span className="flex min-w-0 items-center gap-3">
                    <span
                        aria-hidden="true"
                        className="grid size-9 shrink-0 place-items-center rounded-lg bg-aq-accent/10 text-aq-accent"
                    >
                        <MapPin className="size-4" />
                    </span>
                    <span className="flex min-w-0 flex-col">
                        <span className="flex min-w-0 flex-wrap items-center gap-2">
                            {canView ? (
                                <Link href={propertyUrl(row.uuid)} className={ADDRESS_LINK}>
                                    {row.address}
                                </Link>
                            ) : (
                                <span className="font-medium text-surface-900 dark:text-surface-0">
                                    {row.address}
                                </span>
                            )}
                            {isDeleted(row) ? <Tag variant="destructive">Deleted</Tag> : null}
                        </span>
                        {row.address2 === null || row.address2 === '' ? null : (
                            <span className={`truncate text-xs ${MUTED}`}>{row.address2}</span>
                        )}
                        {/* The city column is hidden on a phone: the street alone repeats. */}
                        <span className={`truncate text-xs sm:hidden ${MUTED}`}>
                            {cityLine(row)}
                        </span>
                    </span>
                </span>
            ),
        },
        {
            accessorKey: 'city',
            header: 'City',
            hideBelow: 'sm',
            className: `max-w-48 truncate ${MUTED}`,
            cell: ({ row }) => row.city ?? <NotSet />,
        },
        {
            accessorKey: 'state',
            header: 'State',
            width: 'w-24',
            hideBelow: 'md',
            className: MUTED,
            cell: ({ row }) => row.state ?? <NotSet />,
        },
        {
            accessorKey: 'zip_code',
            header: 'ZIP',
            width: 'w-28',
            hideBelow: 'lg',
            className: `whitespace-nowrap tabular-nums ${MUTED}`,
            cell: ({ row }) => row.zip_code ?? <NotSet />,
        },
        {
            accessorKey: 'customers_count',
            header: 'People',
            sortable: false,
            align: 'right',
            width: 'w-24',
            hideBelow: 'lg',
            className: `tabular-nums ${MUTED}`,
            cell: ({ row }) => row.customers_count ?? <NotSet />,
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

export default function PropertyIndex({
    properties,
    filters,
    canCreate,
    canView,
    canUpdate,
    canDelete,
    canRestore,
    canBulkDelete,
    canBulkRestore,
    canExport,
}: PropertyIndexProps) {
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const table = useCrudTable({
        endpoint: propertyUrl(),
        defaults: tableDefaultsFrom(filters),
    });
    const writes = useRecordWrites(propertyUrl, PROPERTIES.singular);
    const [pendingDelete, setPendingDelete] = useState<Property | null>(null);
    // A removed row takes its trigger with it; the result summary is where focus lands.
    const [rowRemoved, setRowRemoved] = useState(false);
    const summaryRef = useRef<HTMLParagraphElement>(null);

    const filterError = FILTER_KEYS.map((key) => errors?.[key]).find(Boolean) ?? null;
    const exportFormats: ExportFormat[] = canExport ? [...EXPORT_FORMATS] : [];
    // A table visit would cancel a write in flight, so the controls wait for it.
    const writing = writes.deletePending || writes.writePending;
    const focusSummary = (): void => summaryRef.current?.focus();

    const askDelete = (row: Property): void => {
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

    const rowActions = (row: Property): React.ReactNode => {
        const actions: DataTableRowAction[] = [];
        const deleted = isDeleted(row);

        if (canView) {
            actions.push({
                label: 'View',
                icon: <Eye className="size-4" aria-hidden="true" />,
                href: propertyUrl(row.uuid),
            });
        }

        if (canUpdate && !deleted) {
            actions.push({
                label: 'Edit',
                icon: <Pencil className="size-4" aria-hidden="true" />,
                href: propertyUrl(row.uuid, '/edit'),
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

        return <DataTableRowActions label={`Actions for ${row.address}`} actions={actions} />;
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
                    {properties.total}{' '}
                    {properties.total === 1 ? 'property matches' : 'properties match'} the current
                    view.{' '}
                    {filters.trashed
                        ? 'Showing deleted properties only.'
                        : 'Deleted properties are excluded.'}
                </p>

                <DataTableKit
                    {...table.kitProps}
                    page={properties.current_page}
                    perPage={properties.per_page}
                    columns={columnsFor(canView)}
                    data={properties.data}
                    total={properties.total}
                    loading={table.pending}
                    busy={writing}
                    title={PROPERTIES.title}
                    description={PROPERTIES.description}
                    searchPlaceholder="Search by street, city, state or ZIP…"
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
                    selectionLabel={(row) => singleLineAddress(row)}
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
                    deleteDescription="Selected properties are soft-deleted and can be restored later, as long as the address is not taken and the property still has an owner."
                    error={table.error}
                    actionError={writes.writeError ?? tableErrorFrom(errors) ?? filterError}
                    onRetry={() => router.reload()}
                    emptyTitle={
                        table.hasActiveFilters
                            ? 'No properties match your filters'
                            : 'No properties yet'
                    }
                    emptyDescription={
                        table.hasActiveFilters
                            ? 'Try another search or remove a filter.'
                            : canCreate
                              ? 'Add the first property together with its owner.'
                              : 'Properties appear here once the office adds them.'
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
                                render={<Link href={propertyUrl(undefined, '/create')} />}
                                nativeButton={false}
                                className="h-9"
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                New property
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
                title={`Delete ${PROPERTIES.singular}?`}
                description="The property is soft-deleted and can be restored later, as long as its address is not taken in the meantime."
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={writes.deletePending}
                confirmDisabled={writes.writePending}
                error={writes.deleteError}
                finalFocus={rowRemoved ? summaryRef : undefined}
                onConfirm={confirmDelete}
            >
                <p className={`text-sm ${MUTED}`}>
                    {pendingDelete === null ? null : singleLineAddress(pendingDelete)}
                </p>
            </CrudDialog>
        </>
    );
}

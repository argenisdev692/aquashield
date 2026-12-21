/** The estimate list: server-side table with filters, export and row actions. */
import { Head, Link, usePage } from '@inertiajs/react';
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
import { useRecordWrites } from '@/lib/record-writes';
import { tableDefaultsFrom, tableErrorFrom, withViewerTimeZone } from '@/lib/table';
import EstimateStatusTag from '@/Modules/Estimates/components/EstimateStatusTag';
import {
    estimateUrl,
    isDeletable,
    isDraft,
    money,
    STATUS_OPTIONS,
    TYPE_OPTIONS,
    typeLabel,
    type Estimate,
} from '@/Modules/Estimates/definitions';

interface Props {
    estimates: Modules.Estimates.Data.EstimateCollectionData;
    filters: Modules.Estimates.Data.EstimateFilterData;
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
const LINK =
    'rounded-sm font-semibold text-aq-accent-text underline-offset-4 transition-colors duration-150 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none';

const DATE_RANGE_KEYS = ['created_from', 'created_to'] as const;
const FILTER_KEYS = ['status', 'type', 'claim', 'created_from', 'created_to', 'trashed'];

const FILTERS: CrudFilterDef[] = [
    {
        key: 'status',
        label: 'Status',
        type: 'select',
        placeholder: 'Any status',
        options: STATUS_OPTIONS,
    },
    { key: 'type', label: 'Type', type: 'select', placeholder: 'Any type', options: TYPE_OPTIONS },
    {
        key: 'created',
        label: 'Created',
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

const columnsFor = (canView: boolean): SimpleColumn<Estimate>[] => [
    {
        accessorKey: 'number',
        header: 'Estimate',
        sortable: false,
        hidable: false,
        className: 'min-w-40',
        cell: ({ row }) => (
            <span className="flex min-w-0 flex-col items-start gap-0.5">
                {canView ? (
                    <Link href={estimateUrl(row.uuid)} className={LINK}>
                        {row.number}
                    </Link>
                ) : (
                    <span className="font-semibold">{row.number}</span>
                )}
                <span className={`text-xs ${MUTED}`}>
                    {typeLabel(row.type)}
                    {row.parent_uuid === null ? '' : ' supplement'}
                </span>
                {row.deleted_at === null ? null : <Tag variant="destructive">Deleted</Tag>}
            </span>
        ),
    },
    {
        accessorKey: 'claimant',
        header: 'Customer',
        sortable: false,
        hideBelow: 'md',
        className: 'max-w-64 truncate',
        cell: ({ row }) => row.claimant ?? <NotSet />,
    },
    {
        accessorKey: 'property_address',
        header: 'Property',
        sortable: false,
        hideBelow: 'xl',
        className: `max-w-64 truncate ${MUTED}`,
    },
    {
        accessorKey: 'status',
        header: 'Status',
        sortable: false,
        cell: ({ row }) => <EstimateStatusTag status={row.status} />,
    },
    {
        accessorKey: 'total',
        header: 'Total',
        sortKey: 'total',
        align: 'right',
        className: 'whitespace-nowrap tabular-nums',
        cell: ({ row }) => money(row.total),
    },
    {
        accessorKey: 'net',
        header: 'Net claim',
        sortable: false,
        align: 'right',
        hideBelow: 'lg',
        className: 'whitespace-nowrap tabular-nums',
        cell: ({ row }) => money(row.net),
    },
    {
        accessorKey: 'created_at',
        header: 'Created',
        align: 'right',
        hideBelow: 'xl',
        className: `whitespace-nowrap tabular-nums ${MUTED}`,
        cell: ({ row }) => formatDateTime(row.created_at) || <NotSet />,
    },
];

export default function EstimatesIndex({
    estimates,
    filters,
    canCreate,
    canView,
    canUpdate,
    canDelete,
    canRestore,
    canBulkDelete,
    canBulkRestore,
    canExport,
}: Props) {
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const table = useCrudTable({ endpoint: estimateUrl(), defaults: tableDefaultsFrom(filters) });
    const writes = useRecordWrites(estimateUrl, 'estimate');
    const [pendingDelete, setPendingDelete] = useState<Estimate | null>(null);
    // A removed row takes its trigger with it: focus lands on the result summary.
    const [rowRemoved, setRowRemoved] = useState(false);
    const summaryRef = useRef<HTMLParagraphElement>(null);

    const filterError = FILTER_KEYS.map((key) => errors?.[key]).find(Boolean) ?? null;
    const writing = writes.deletePending || writes.writePending;
    const focusSummary = (): void => summaryRef.current?.focus();

    const rowActions = (row: Estimate): React.ReactNode => {
        const actions: DataTableRowAction[] = [];
        const deleted = row.deleted_at !== null;

        if (canView) {
            actions.push({
                label: 'View',
                icon: <Eye className="size-4" aria-hidden="true" />,
                href: estimateUrl(row.uuid),
            });
        }

        if (canUpdate && isDraft(row)) {
            actions.push({
                label: 'Edit',
                icon: <Pencil className="size-4" aria-hidden="true" />,
                href: estimateUrl(row.uuid, '/edit'),
            });
        }

        if (canRestore && deleted) {
            actions.push({
                label: 'Restore',
                icon: <RotateCcw className="size-4" aria-hidden="true" />,
                onClick: () => writes.restore(row.uuid, focusSummary),
            });
        }

        if (canDelete && isDeletable(row)) {
            actions.push({
                label: 'Delete',
                icon: <Trash2 className="size-4" aria-hidden="true" />,
                destructive: true,
                onClick: () => {
                    writes.clearErrors();
                    setRowRemoved(false);
                    setPendingDelete(row);
                },
            });
        }

        return <DataTableRowActions label={`Actions for ${row.number}`} actions={actions} />;
    };

    return (
        <AppLayout title="Estimates">
            <Head title="Estimates" />

            <div className="flex flex-col gap-4">
                <p
                    ref={summaryRef}
                    role="status"
                    tabIndex={-1}
                    className={`rounded-sm text-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus ${MUTED}`}
                >
                    {estimates.total}{' '}
                    {estimates.total === 1 ? 'estimate matches' : 'estimates match'} the current
                    view.{' '}
                    {filters.trashed
                        ? 'Showing deleted estimates only.'
                        : 'Deleted estimates are excluded.'}
                </p>

                {filters.claim === null ? null : (
                    <p className="text-sm">
                        Showing the estimates of one claim.{' '}
                        <Link href={estimateUrl()} className={LINK}>
                            Show all estimates
                        </Link>
                    </p>
                )}

                <DataTableKit
                    {...table.kitProps}
                    page={estimates.current_page}
                    perPage={estimates.per_page}
                    columns={columnsFor(canView)}
                    data={estimates.data}
                    total={estimates.total}
                    loading={table.pending}
                    busy={writing}
                    title="All estimates"
                    description="Priced estimates of your claims."
                    searchPlaceholder="Search by claim, customer or address…"
                    rowState={(row) => (row.deleted_at === null ? 'default' : 'deleted')}
                    rowActions={rowActions}
                    filterCount={table.activeFilterCount}
                    hasActiveFilters={table.hasActiveFilters}
                    filters={
                        <CrudFilters
                            defs={FILTERS}
                            state={table.state}
                            onChange={(patch) =>
                                table.setFilters(
                                    withViewerTimeZone(table.state.filters, patch, DATE_RANGE_KEYS),
                                )
                            }
                            disabled={table.pending || writing}
                        />
                    }
                    onResetFilters={table.reset}
                    exportFormats={canExport ? ['csv', 'xlsx', 'pdf'] : []}
                    exportHref={canExport ? table.exportUrl : undefined}
                    selectionLabel={(row) => row.number}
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
                    deleteDescription="Only draft and rejected estimates are deleted; sent and approved ones are skipped. They can be restored later."
                    error={table.error}
                    actionError={writes.writeError ?? tableErrorFrom(errors) ?? filterError}
                    onRetry={table.retry}
                    emptyTitle={
                        table.hasActiveFilters
                            ? 'No estimates match your filters'
                            : 'No estimates yet'
                    }
                    emptyDescription={
                        table.hasActiveFilters
                            ? 'Try another search or remove a filter.'
                            : 'Register a claim’s scope sheet, then create its estimate.'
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
                                render={<Link href={estimateUrl(undefined, '/create')} />}
                                nativeButton={false}
                                size="header"
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                New estimate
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
                title="Delete estimate?"
                description="The estimate is soft-deleted and can be restored later."
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={writes.deletePending}
                confirmDisabled={writes.writePending}
                error={writes.deleteError}
                finalFocus={rowRemoved ? summaryRef : undefined}
                onConfirm={() => {
                    if (pendingDelete !== null) {
                        writes.remove(pendingDelete.uuid, () => {
                            setRowRemoved(true);
                            setPendingDelete(null);
                        });
                    }
                }}
            >
                <p className={`text-sm ${MUTED}`}>{pendingDelete?.number}</p>
            </CrudDialog>
        </AppLayout>
    );
}

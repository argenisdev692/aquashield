/** The invoice list: server-side table with filters, export and row actions. */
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
import { useRecordWrites } from '@/lib/record-writes';
import { tableDefaultsFrom, tableErrorFrom } from '@/lib/table';
import { money } from '@/Modules/Estimates/definitions';
import InvoiceStatusTag from '@/Modules/Invoices/components/InvoiceStatusTag';
import {
    day,
    invoiceUrl,
    isDeletable,
    isDraft,
    STATUS_OPTIONS,
    type Invoice,
} from '@/Modules/Invoices/definitions';

interface Props {
    invoices: Modules.Invoices.Data.InvoiceCollectionData;
    filters: Modules.Invoices.Data.InvoiceFilterData;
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

const FILTER_KEYS = ['status', 'claim', 'date_from', 'date_to', 'trashed'];

const FILTERS: CrudFilterDef[] = [
    {
        key: 'status',
        label: 'Status',
        type: 'select',
        placeholder: 'Any status',
        options: STATUS_OPTIONS,
    },
    {
        key: 'date',
        label: 'Invoice date',
        type: 'date-range',
        fromKey: 'date_from',
        toKey: 'date_to',
    },
    {
        key: 'trashed',
        label: 'Records',
        type: 'select',
        placeholder: 'Active only',
        options: [{ value: '1', label: 'Deleted only' }],
    },
];

const columnsFor = (canView: boolean): SimpleColumn<Invoice>[] => [
    {
        accessorKey: 'number',
        header: 'Invoice',
        sortable: false,
        hidable: false,
        className: 'min-w-36',
        cell: ({ row }) => (
            <span className="flex min-w-0 flex-col items-start gap-0.5">
                {canView ? (
                    <Link href={invoiceUrl(row.uuid)} className={LINK}>
                        {row.number}
                    </Link>
                ) : (
                    <span className="font-semibold">{row.number}</span>
                )}
                <span className={`text-xs ${MUTED}`}>{row.claim_reference}</span>
                {row.deleted_at === null ? null : <Tag variant="destructive">Deleted</Tag>}
            </span>
        ),
    },
    {
        accessorKey: 'bill_to_name',
        header: 'Bill to',
        sortable: false,
        hideBelow: 'md',
        className: 'max-w-64 truncate',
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
        cell: ({ row }) => <InvoiceStatusTag status={row.status} />,
    },
    {
        accessorKey: 'invoice_date',
        header: 'Date',
        sortKey: 'invoice_date',
        hideBelow: 'lg',
        className: 'whitespace-nowrap tabular-nums',
        cell: ({ row }) => day(row.invoice_date) || <NotSet />,
    },
    {
        accessorKey: 'total',
        header: 'Total',
        sortKey: 'total',
        align: 'right',
        hideBelow: 'sm',
        className: 'whitespace-nowrap tabular-nums',
        cell: ({ row }) => money(row.total),
    },
    {
        accessorKey: 'balance_due',
        header: 'Balance due',
        sortKey: 'balance_due',
        align: 'right',
        className: 'whitespace-nowrap tabular-nums',
        cell: ({ row }) => money(row.balance_due),
    },
];

export default function InvoicesIndex({
    invoices,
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
    const table = useCrudTable({ endpoint: invoiceUrl(), defaults: tableDefaultsFrom(filters) });
    const writes = useRecordWrites(invoiceUrl, 'invoice');
    const [pendingDelete, setPendingDelete] = useState<Invoice | null>(null);
    // A removed row takes its trigger with it: focus lands on the result summary.
    const [rowRemoved, setRowRemoved] = useState(false);
    const summaryRef = useRef<HTMLParagraphElement>(null);

    const filterError = FILTER_KEYS.map((key) => errors?.[key]).find(Boolean) ?? null;
    const writing = writes.deletePending || writes.writePending;
    const focusSummary = (): void => summaryRef.current?.focus();

    const rowActions = (row: Invoice): React.ReactNode => {
        const actions: DataTableRowAction[] = [];
        const deleted = row.deleted_at !== null;

        if (canView) {
            actions.push({
                label: 'View',
                icon: <Eye className="size-4" aria-hidden="true" />,
                href: invoiceUrl(row.uuid),
            });
        }

        if (canUpdate && isDraft(row)) {
            actions.push({
                label: 'Edit',
                icon: <Pencil className="size-4" aria-hidden="true" />,
                href: invoiceUrl(row.uuid, '/edit'),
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
        <AppLayout title="Invoices">
            <Head title="Invoices" />

            <div className="flex flex-col gap-4">
                <p
                    ref={summaryRef}
                    role="status"
                    tabIndex={-1}
                    className={`rounded-sm text-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus ${MUTED}`}
                >
                    {invoices.total} {invoices.total === 1 ? 'invoice matches' : 'invoices match'}{' '}
                    the current view.{' '}
                    {filters.trashed
                        ? 'Showing deleted invoices only.'
                        : 'Deleted invoices are excluded.'}
                </p>

                {filters.claim === null ? null : (
                    <p className="text-sm">
                        Showing the invoices of one claim.{' '}
                        <Link href={invoiceUrl()} className={LINK}>
                            Show all invoices
                        </Link>
                    </p>
                )}

                <DataTableKit
                    {...table.kitProps}
                    page={invoices.current_page}
                    perPage={invoices.per_page}
                    columns={columnsFor(canView)}
                    data={invoices.data}
                    total={invoices.total}
                    loading={table.pending}
                    busy={writing}
                    title="All invoices"
                    description="Bills for the approved estimates of your claims."
                    searchPlaceholder="Search by number, claim or customer…"
                    rowState={(row) => (row.deleted_at === null ? 'default' : 'deleted')}
                    rowActions={rowActions}
                    filterCount={table.activeFilterCount}
                    hasActiveFilters={table.hasActiveFilters}
                    filters={
                        <CrudFilters
                            defs={FILTERS}
                            state={table.state}
                            onChange={table.setFilters}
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
                    deleteDescription="Only draft and cancelled invoices are deleted; sent and paid ones are skipped. They can be restored later."
                    error={table.error}
                    actionError={writes.writeError ?? tableErrorFrom(errors) ?? filterError}
                    onRetry={table.retry}
                    emptyTitle={
                        table.hasActiveFilters
                            ? 'No invoices match your filters'
                            : 'No invoices yet'
                    }
                    emptyDescription={
                        table.hasActiveFilters
                            ? 'Try another search or remove a filter.'
                            : 'Approve a claim’s estimate, then create its invoice.'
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
                                render={<Link href={invoiceUrl(undefined, '/create')} />}
                                nativeButton={false}
                                size="header"
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                New invoice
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
                title="Delete invoice?"
                description="The invoice is soft-deleted and can be restored later."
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

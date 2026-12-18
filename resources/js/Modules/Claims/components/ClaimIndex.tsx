/** The claim list: server-side table with filters, export and row actions. */
import { Link, usePage } from '@inertiajs/react';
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
import { tableDefaultsFrom, tableErrorFrom, withViewerTimeZone } from '@/lib/table';
import { useRecordWrites } from '@/lib/record-writes';
import {
    CLAIMS,
    claimUrl,
    CTA,
    DATE_RANGE_KEYS,
    day,
    EXPORT_FORMATS,
    isDeleted,
    OUTLINE_ACCENT,
    type Claim,
    type Option,
} from '../definitions';
import StatusBadge from './StatusBadge';

export interface ClaimIndexProps {
    claims: Modules.Claims.Data.ClaimCollectionData;
    filters: Modules.Claims.Data.ClaimFilterData;
    statusOptions: Option[];
    damageTypeOptions: Option[];
    insuranceCompanyOptions: Option[];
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

const FILTER_KEYS = [
    'claim_status',
    'type_damage',
    'insurance_company',
    'date_of_loss_from',
    'date_of_loss_to',
    'created_from',
    'created_to',
    'trashed',
    'uuids',
];

const filterDefs = (
    statuses: Option[],
    damageTypes: Option[],
    insurers: Option[],
): CrudFilterDef[] => [
    {
        key: 'claim_status',
        label: 'Status',
        type: 'select',
        placeholder: 'Any status',
        options: statuses,
    },
    {
        key: 'type_damage',
        label: 'Damage type',
        type: 'select',
        placeholder: 'Any damage',
        options: damageTypes,
    },
    {
        key: 'insurance_company',
        label: 'Insurance company',
        type: 'select',
        placeholder: 'Any insurer',
        options: insurers,
    },
    {
        key: 'date_of_loss',
        label: 'Date of loss',
        type: 'date-range',
        fromKey: 'date_of_loss_from',
        toKey: 'date_of_loss_to',
    },
    {
        key: 'created',
        label: 'Filed',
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

function columnsFor(canView: boolean): SimpleColumn<Claim>[] {
    return [
        {
            accessorKey: 'claim_internal_id',
            header: 'Claim',
            sortKey: 'claim_internal_id',
            hidable: false,
            className: 'min-w-40',
            cell: ({ row }) => (
                <span className="flex min-w-0 flex-col">
                    <span className="flex flex-wrap items-center gap-2">
                        {canView ? (
                            <Link href={claimUrl(row.uuid)} className={LINK}>
                                {row.claim_internal_id}
                            </Link>
                        ) : (
                            <span className="font-semibold text-surface-900 dark:text-surface-0">
                                {row.claim_internal_id}
                            </span>
                        )}
                        {isDeleted(row) ? (
                            <Tag variant="destructive" className="tracking-normal normal-case">
                                Deleted
                            </Tag>
                        ) : null}
                    </span>
                    <span className={`truncate text-xs ${MUTED}`}>Policy {row.policy_number}</span>
                </span>
            ),
        },
        {
            accessorKey: 'customer',
            header: 'Customer',
            sortable: false,
            className: 'max-w-64 truncate',
            cell: ({ row }) => row.customer?.label ?? <NotSet />,
        },
        {
            accessorKey: 'property',
            header: 'Property',
            sortable: false,
            hideBelow: 'lg',
            className: 'max-w-64 truncate',
            cell: ({ row }) => row.property.label,
        },
        {
            accessorKey: 'claim_status',
            header: 'Status',
            sortable: false,
            hideBelow: 'sm',
            cell: ({ row }) => (
                <StatusBadge label={row.claim_status.label} color={row.claim_status_color} />
            ),
        },
        {
            accessorKey: 'type_damage',
            header: 'Damage',
            sortable: false,
            hideBelow: 'xl',
            className: MUTED,
            cell: ({ row }) => row.type_damage.label,
        },
        {
            accessorKey: 'date_of_loss',
            header: 'Date of loss',
            sortKey: 'date_of_loss',
            hideBelow: 'md',
            className: `whitespace-nowrap tabular-nums ${MUTED}`,
            cell: ({ row }) => day(row.date_of_loss) || <NotSet />,
        },
        {
            accessorKey: 'created_at',
            header: 'Filed',
            align: 'right',
            hideBelow: 'xl',
            className: `whitespace-nowrap tabular-nums ${MUTED}`,
            cell: ({ row }) => formatDateTime(row.created_at) || <NotSet />,
        },
    ];
}

export default function ClaimIndex({
    claims,
    filters,
    statusOptions,
    damageTypeOptions,
    insuranceCompanyOptions,
    canCreate,
    canView,
    canUpdate,
    canDelete,
    canRestore,
    canBulkDelete,
    canBulkRestore,
    canExport,
}: ClaimIndexProps) {
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const table = useCrudTable({ endpoint: claimUrl(), defaults: tableDefaultsFrom(filters) });
    const writes = useRecordWrites(claimUrl, CLAIMS.singular);
    const [pendingDelete, setPendingDelete] = useState<Claim | null>(null);
    const [rowRemoved, setRowRemoved] = useState(false);
    const summaryRef = useRef<HTMLParagraphElement>(null);

    const filterError = FILTER_KEYS.map((key) => errors?.[key]).find(Boolean) ?? null;
    const exportFormats: ExportFormat[] = canExport ? [...EXPORT_FORMATS] : [];
    const writing = writes.deletePending || writes.writePending;
    const focusSummary = (): void => summaryRef.current?.focus();

    const rowActions = (row: Claim): React.ReactNode => {
        const actions: DataTableRowAction[] = [];
        const deleted = isDeleted(row);

        if (canView) {
            actions.push({
                label: 'View',
                icon: <Eye className="size-4" aria-hidden="true" />,
                href: claimUrl(row.uuid),
            });
        }

        if (canUpdate && !deleted) {
            actions.push({
                label: 'Edit',
                icon: <Pencil className="size-4" aria-hidden="true" />,
                href: claimUrl(row.uuid, '/edit'),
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
                onClick: () => {
                    writes.clearErrors();
                    setRowRemoved(false);
                    setPendingDelete(row);
                },
            });
        }

        return (
            <DataTableRowActions
                label={`Actions for claim ${row.claim_internal_id}`}
                actions={actions}
            />
        );
    };

    return (
        <>
            <div className="flex flex-col gap-4">
                <p
                    ref={summaryRef}
                    role="status"
                    tabIndex={-1}
                    className={`rounded-sm text-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus ${MUTED}`}
                >
                    {claims.total} {claims.total === 1 ? 'claim matches' : 'claims match'} the
                    current view.{' '}
                    {filters.trashed
                        ? 'Showing deleted claims only.'
                        : 'Deleted claims are excluded.'}
                </p>

                <DataTableKit
                    {...table.kitProps}
                    page={claims.current_page}
                    perPage={claims.per_page}
                    columns={columnsFor(canView)}
                    data={claims.data}
                    total={claims.total}
                    loading={table.pending}
                    busy={writing}
                    title={CLAIMS.title}
                    description={CLAIMS.description}
                    searchPlaceholder="Search by number, customer or address…"
                    rowState={(row) => (isDeleted(row) ? 'deleted' : 'default')}
                    rowActions={rowActions}
                    filterCount={table.activeFilterCount}
                    hasActiveFilters={table.hasActiveFilters}
                    filters={
                        <CrudFilters
                            defs={filterDefs(
                                statusOptions,
                                damageTypeOptions,
                                insuranceCompanyOptions,
                            )}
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
                    exportFormats={exportFormats}
                    exportHref={canExport ? table.exportUrl : undefined}
                    selectionLabel={(row) => row.claim_internal_id}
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
                    deleteDescription="Selected claims are soft-deleted and can be restored later."
                    error={table.error}
                    actionError={writes.writeError ?? tableErrorFrom(errors) ?? filterError}
                    onRetry={table.retry}
                    emptyTitle={
                        table.hasActiveFilters ? 'No claims match your filters' : 'No claims yet'
                    }
                    emptyDescription={
                        table.hasActiveFilters
                            ? 'Try another search or remove a filter.'
                            : 'Filed claims appear here.'
                    }
                    emptyAction={
                        table.hasActiveFilters ? (
                            <Button
                                variant="outline"
                                size="lg"
                                className={OUTLINE_ACCENT}
                                onClick={table.reset}
                            >
                                Clear all filters
                            </Button>
                        ) : null
                    }
                    actions={
                        canCreate ? (
                            <Button
                                render={<Link href={claimUrl(undefined, '/create')} />}
                                nativeButton={false}
                                className={`h-9 ${CTA}`}
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                New claim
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
                title="Delete claim?"
                description="The claim is soft-deleted and can be restored later."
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
                <p className={`text-sm ${MUTED}`}>{pendingDelete?.claim_internal_id}</p>
            </CrudDialog>
        </>
    );
}

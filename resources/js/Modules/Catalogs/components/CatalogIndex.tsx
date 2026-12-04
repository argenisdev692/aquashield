import { Link, router, usePage } from '@inertiajs/react';
import { Eye, Pencil, Plus, RotateCcw, Trash2 } from 'lucide-react';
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
import { useCrudTable } from '@/lib/crud-table';
import { formatDateTime, formatIsoDate } from '@/lib/date';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { formatPhoneDisplay } from '@/lib/phone';
import { tableDefaultsFrom, tableErrorFrom } from '@/lib/table';
import {
    catalogName,
    severityLabel,
    type CatalogDefinition,
    type CatalogField,
    type CatalogPage,
    type CatalogRecord,
} from '../definitions';

export interface CatalogIndexProps {
    records: CatalogPage;
    filters: { search: string | null; trashed: boolean; sort: string; perPage: number };
    canCreate: boolean;
    canView: boolean;
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
    canBulkDelete: boolean;
    canBulkRestore: boolean;
}

const filterDefs: CrudFilterDef[] = [
    {
        key: 'trashed',
        label: 'Records',
        type: 'select',
        placeholder: 'Active only',
        options: [{ value: '1', label: 'Deleted only' }],
    },
];

const MUTED = 'text-surface-600 dark:text-surface-300';

function cellText(field: CatalogField, value: string | null | undefined): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    switch (field.kind) {
        case 'phone':
            return formatPhoneDisplay(value);
        case 'severity':
            return severityLabel(value);
        case 'date':
            return formatIsoDate(value) || '—';
        default:
            return value;
    }
}

function columnsFor(catalog: CatalogDefinition): SimpleColumn<CatalogRecord>[] {
    const sortable = (key: string): boolean => catalog.sortable.includes(key);

    return [
        {
            accessorKey: catalog.nameKey,
            header: catalog.nameLabel,
            hidable: false,
            className: 'min-w-48',
            cell: ({ row }): React.ReactNode => (
                <span className="flex min-w-0 flex-col items-start">
                    <span className="truncate font-medium text-surface-900 dark:text-surface-0">
                        {catalogName(catalog, row)}
                    </span>
                    {row.deleted_at !== null ? <Tag variant="destructive">Deleted</Tag> : null}
                </span>
            ),
        },
        ...catalog.fields
            .filter((field) => field.column === true)
            .map((field): SimpleColumn<CatalogRecord> => ({
                accessorKey: field.key,
                header: field.label,
                sortable: sortable(field.key),
                className: `max-w-72 ${MUTED}`,
                cell: ({ row }): React.ReactNode => (
                    <span className="block truncate" title={row[field.key] ?? undefined}>
                        {cellText(field, row[field.key])}
                    </span>
                ),
            })),
        {
            accessorKey: 'created_at',
            header: 'Created',
            align: 'right',
            width: 'w-38',
            className: `whitespace-nowrap tabular-nums ${MUTED}`,
            cell: ({ row }): React.ReactNode => formatDateTime(row.created_at) || '—',
        },
    ];
}

export default function CatalogIndex({
    catalog,
    records,
    filters,
    canCreate,
    canView,
    canUpdate,
    canDelete,
    canRestore,
    canBulkDelete,
    canBulkRestore,
}: CatalogIndexProps & { catalog: CatalogDefinition }) {
    const page = usePage<{ errors?: Record<string, string> }>();
    const base = `/${catalog.resource}`;
    const [pendingDelete, setPendingDelete] = useState<CatalogRecord | null>(null);
    const [deletePending, setDeletePending] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const [writePending, setWritePending] = useState(false);
    const [writeError, setWriteError] = useState<string | null>(null);
    const table = useCrudTable({ endpoint: base, defaults: tableDefaultsFrom(filters) });

    const writeOptions = () => ({
        preserveScroll: true,
        ...writeFailureHandlers(setWriteError, 'The action could not be completed. Try again.'),
        onFinish: () => setWritePending(false),
    });

    const startWrite = (): void => {
        setWriteError(null);
        setWritePending(true);
    };

    const bulk = (action: 'bulk-delete' | 'bulk-restore', rows: CatalogRecord[]): void => {
        startWrite();
        router.post(`${base}/${action}`, { uuids: rows.map((row) => row.uuid) }, writeOptions());
    };

    const restore = (row: CatalogRecord): void => {
        if (writePending) {
            return;
        }

        startWrite();
        router.patch(`${base}/${row.uuid}/restore`, {}, writeOptions());
    };

    const confirmDelete = (): void => {
        if (pendingDelete === null || deletePending) {
            return;
        }

        setDeletePending(true);
        setDeleteError(null);
        router.delete(`${base}/${pendingDelete.uuid}`, {
            preserveScroll: true,
            ...writeFailureHandlers(
                setDeleteError,
                `The ${catalog.singular} could not be deleted. Try again.`,
            ),
            onSuccess: () => setPendingDelete(null),
            onFinish: () => setDeletePending(false),
        });
    };

    const rowActions = (row: CatalogRecord): React.ReactNode => {
        const actions: DataTableRowAction[] = [];
        const deleted = row.deleted_at !== null;

        if (canView) {
            actions.push({
                label: 'View',
                icon: <Eye className="size-4" aria-hidden="true" />,
                href: `${base}/${row.uuid}`,
            });
        }

        if (canUpdate && !deleted) {
            actions.push({
                label: 'Edit',
                icon: <Pencil className="size-4" aria-hidden="true" />,
                href: `${base}/${row.uuid}/edit`,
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
                onClick: () => {
                    setWriteError(null);
                    setDeleteError(null);
                    setPendingDelete(row);
                },
            });
        }

        return (
            <DataTableRowActions
                label={`Actions for ${catalogName(catalog, row)}`}
                actions={actions}
            />
        );
    };

    return (
        <>
            <div className="flex flex-col gap-4">
                <p className={`text-sm ${MUTED}`}>
                    {records.total} {records.total === 1 ? 'record matches' : 'records match'} the
                    current view.{' '}
                    {filters.trashed
                        ? 'Showing deleted records only.'
                        : 'Deleted records are excluded.'}
                </p>

                <DataTableKit
                    {...table.kitProps}
                    page={records.current_page}
                    perPage={records.per_page}
                    columns={columnsFor(catalog)}
                    data={records.data}
                    total={records.total}
                    loading={table.pending}
                    busy={deletePending || writePending}
                    title={`All ${catalog.plural}`}
                    description="Reference list used when a claim is taken."
                    searchPlaceholder={`Search ${catalog.plural}…`}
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
                    selectionLabel={(row) => catalogName(catalog, row)}
                    onBulkDelete={canBulkDelete ? (rows) => bulk('bulk-delete', rows) : undefined}
                    onBulkRestore={
                        canBulkRestore ? (rows) => bulk('bulk-restore', rows) : undefined
                    }
                    deleteDescription="Selected records are soft-deleted and can be restored later."
                    error={table.error}
                    actionError={writeError ?? tableErrorFrom(page.props.errors)}
                    onRetry={() => router.reload()}
                    emptyTitle={
                        table.hasActiveFilters
                            ? `No ${catalog.plural} match your filters`
                            : `No ${catalog.plural} yet`
                    }
                    emptyDescription={
                        table.hasActiveFilters
                            ? 'Try another search or remove a filter.'
                            : `Create the first ${catalog.singular}.`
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
                                render={<Link href={`${base}/create`} />}
                                nativeButton={false}
                                className="h-9"
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                Add {catalog.singular}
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
                title={`Delete ${catalog.singular}?`}
                description="The record is soft-deleted and can be restored later."
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={deletePending}
                error={deleteError}
                onConfirm={confirmDelete}
            >
                <p className={`text-sm ${MUTED}`}>
                    {pendingDelete === null ? null : catalogName(catalog, pendingDelete)}
                </p>
            </CrudDialog>
        </>
    );
}

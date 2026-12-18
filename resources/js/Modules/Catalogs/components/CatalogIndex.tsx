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
    type SimpleColumn,
} from '@/Components/DataTable';
import NotSet from '@/Components/NotSet';
import { Button } from '@/Components/ui/button';
import { Tag } from '@/Components/ui/tag';
import { useCrudTable } from '@/lib/crud-table';
import { formatDateTime, formatIsoDate } from '@/lib/date';
import { interruptibleWriteHandlers } from '@/lib/inertia-errors';
import { formatPhoneDisplay } from '@/lib/phone';
import { tableDefaultsFrom, tableErrorFrom } from '@/lib/table';
import {
    catalogName,
    optionLabel,
    type CatalogDefinition,
    type CatalogField,
    type CatalogPage,
    type CatalogRecord,
} from '../definitions';
import ColorBadge from '@/Components/ColorBadge';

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

const TRASHED_FILTER: CrudFilterDef = {
    key: 'trashed',
    label: 'Records',
    type: 'select',
    placeholder: 'Active only',
    options: [{ value: '1', label: 'Deleted only' }],
};

const filtersFor = (catalog: CatalogDefinition): CrudFilterDef[] => [
    ...catalog.fields.flatMap((field): CrudFilterDef[] =>
        field.filterAllLabel === undefined
            ? []
            : [
                  {
                      key: field.key,
                      label: field.label,
                      type: 'select',
                      placeholder: field.filterAllLabel,
                      options: field.options ?? [],
                  },
              ],
    ),
    TRASHED_FILTER,
];

const MUTED = 'text-surface-600 dark:text-surface-300';

/** The cell's content, or `null` when there is nothing to show. */
function cellContent(field: CatalogField, value: string | null | undefined): React.ReactNode {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    switch (field.kind) {
        case 'phone':
            return formatPhoneDisplay(value);
        case 'select':
            return optionLabel(field, value);
        case 'date':
            return formatIsoDate(value) || null;
        case 'color':
            return <ColorBadge color={value}>{value}</ColorBadge>;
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
                        {cellContent(field, row[field.key]) ?? <NotSet />}
                    </span>
                ),
            })),
        {
            accessorKey: 'created_at',
            header: 'Created',
            align: 'right',
            width: 'w-38',
            className: `whitespace-nowrap tabular-nums ${MUTED}`,
            cell: ({ row }): React.ReactNode => formatDateTime(row.created_at) || <NotSet />,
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
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const base = `/${catalog.resource}`;
    const [pendingDelete, setPendingDelete] = useState<CatalogRecord | null>(null);
    const [deletePending, setDeletePending] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const [writePending, setWritePending] = useState(false);
    const [writeError, setWriteError] = useState<string | null>(null);
    const table = useCrudTable({ endpoint: base, defaults: tableDefaultsFrom(filters) });
    /*
     * A deleted or restored row takes its trigger with it, which would leave
     * focus on `<body>`. The result summary is the stable place to land.
     */
    const [rowRemoved, setRowRemoved] = useState(false);
    const summaryRef = useRef<HTMLParagraphElement>(null);
    const filterDefs = filtersFor(catalog);
    // This screen's own filter keys: the shared `tableErrorFrom` list does not
    // know them, and a refused one must not pass off the previous rows.
    const filterError = filterDefs.map((def) => errors?.[def.key]).find(Boolean) ?? null;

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

    const bulk = (action: 'bulk-delete' | 'bulk-restore', rows: CatalogRecord[]): void => {
        if (startWrite()) {
            router.post(
                `${base}/${action}`,
                { uuids: rows.map((row) => row.uuid) },
                writeOptions(),
            );
        }
    };

    const restore = (row: CatalogRecord): void => {
        if (startWrite()) {
            router.patch(`${base}/${row.uuid}/restore`, {}, writeOptions());
        }
    };

    const confirmDelete = (): void => {
        if (pendingDelete === null || deletePending) {
            return;
        }

        setDeletePending(true);
        setDeleteError(null);
        router.delete(`${base}/${pendingDelete.uuid}`, {
            preserveScroll: true,
            ...interruptibleWriteHandlers(
                setDeleteError,
                `The ${catalog.singular} could not be deleted. Try again.`,
            ),
            onSuccess: () => {
                setRowRemoved(true);
                setPendingDelete(null);
            },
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
                    setRowRemoved(false);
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
                <p
                    ref={summaryRef}
                    role="status"
                    tabIndex={-1}
                    className={`rounded-sm text-sm transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none ${MUTED}`}
                >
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
                    description={
                        catalog.description ?? 'Reference list used when a claim is taken.'
                    }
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
                    deleteDescription={
                        catalog.deleteNote ??
                        'Selected records are soft-deleted and can be restored later.'
                    }
                    error={table.error}
                    actionError={writeError ?? tableErrorFrom(errors) ?? filterError}
                    onRetry={table.retry}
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
                description={
                    catalog.deleteNote ?? 'The record is soft-deleted and can be restored later.'
                }
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={deletePending}
                // A second write would cancel the one still in flight.
                confirmDisabled={writePending}
                error={deleteError}
                finalFocus={rowRemoved ? summaryRef : undefined}
                onConfirm={confirmDelete}
            >
                <p className={`text-sm ${MUTED}`}>
                    {pendingDelete === null ? null : catalogName(catalog, pendingDelete)}
                </p>
            </CrudDialog>
        </>
    );
}

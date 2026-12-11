import { Link, router, usePage } from '@inertiajs/react';
import { Download, Eye, Pencil, Plus, RotateCcw, Trash2 } from 'lucide-react';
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
import { formatBytes } from '@/lib/files';
import { interruptibleWriteHandlers } from '@/lib/inertia-errors';
import { tableDefaultsFrom, tableErrorFrom } from '@/lib/table';
import {
    assigneeLabels,
    esxFileDownloadUrl,
    esxFileUrl,
    ESX_EXPORT_FORMATS,
    ESX_FILES,
    isDeleted,
    type EsxFile,
} from '../definitions';

type Option = Shared.Application.DTOs.SelectOptionData;

export interface EsxFileIndexProps {
    files: Modules.EsxFiles.Data.EsxFileCollectionData;
    filters: Modules.EsxFiles.Data.EsxFileFilterData;
    /** Sent only to someone who may assign: an adjuster is not given the others. */
    publicAdjusters?: Option[];
    canCreate: boolean;
    canView: boolean;
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
    canBulkDelete: boolean;
    canBulkRestore: boolean;
    canExport: boolean;
}

const NO_ADJUSTERS: Option[] = [];

/** Names shown in the list before it folds the rest into a count. */
const VISIBLE_ASSIGNEES = 2;

const MUTED = 'text-surface-600 dark:text-surface-300';

const NAME_LINK =
    'rounded-sm font-medium text-surface-900 underline-offset-2 transition-colors duration-150 hover:text-aq-accent hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:text-surface-0';

/** A signed-link redirect: a full navigation, because an Inertia visit would fetch it as XHR. */
const navigateTo = (url: string): void => window.location.assign(url);

function SharedWith({ file }: { file: EsxFile }) {
    const names = assigneeLabels(file);

    if (names === null) {
        return <span className={MUTED}>Shared with you</span>;
    }

    if (names.length === 0) {
        return <span className={MUTED}>Not shared</span>;
    }

    const rest = names.length - VISIBLE_ASSIGNEES;

    return (
        <span className="block truncate" title={names.join(', ')}>
            {names.slice(0, VISIBLE_ASSIGNEES).join(', ')}
            {rest > 0 ? ` +${rest}` : ''}
        </span>
    );
}

function columnsFor(canView: boolean): SimpleColumn<EsxFile>[] {
    return [
        {
            accessorKey: 'file_name',
            header: 'Name',
            hidable: false,
            className: 'min-w-56 break-words',
            cell: ({ row }) => (
                <span className="flex min-w-0 flex-wrap items-center gap-2">
                    {canView ? (
                        <Link href={esxFileUrl(row.uuid)} className={NAME_LINK}>
                            {row.file_name}
                        </Link>
                    ) : (
                        <span className="font-medium text-surface-900 dark:text-surface-0">
                            {row.file_name}
                        </span>
                    )}
                    {isDeleted(row) ? <Tag variant="destructive">Deleted</Tag> : null}
                </span>
            ),
        },
        {
            accessorKey: 'file_size',
            header: 'Size',
            align: 'right',
            width: 'w-28',
            hideBelow: 'sm',
            className: `whitespace-nowrap tabular-nums ${MUTED}`,
            cell: ({ row }) => formatBytes(row.file_size),
        },
        {
            accessorKey: 'uploader',
            header: 'Uploaded by',
            sortable: false,
            hideBelow: 'md',
            className: `max-w-48 truncate ${MUTED}`,
            cell: ({ row }) => row.uploader?.label ?? <NotSet />,
        },
        {
            accessorKey: 'assignees',
            header: 'Shared with',
            sortable: false,
            hideBelow: 'lg',
            className: `max-w-56 ${MUTED}`,
            cell: ({ row }) => <SharedWith file={row} />,
        },
        {
            accessorKey: 'created_at',
            header: 'Uploaded',
            align: 'right',
            width: 'w-38',
            hideBelow: 'xl',
            className: `whitespace-nowrap tabular-nums ${MUTED}`,
            cell: ({ row }) => formatDateTime(row.created_at) || <NotSet />,
        },
    ];
}

const filtersFor = (adjusters: readonly Option[]): CrudFilterDef[] => [
    // Without the option list (an adjuster) there is nobody to filter by.
    ...(adjusters.length === 0
        ? []
        : [
              {
                  key: 'uploaded_by',
                  label: 'Uploaded by',
                  type: 'select',
                  placeholder: 'Anyone',
                  searchable: true,
                  options: adjusters,
              } satisfies CrudFilterDef,
              {
                  key: 'public_adjuster',
                  label: 'Shared with',
                  type: 'select',
                  placeholder: 'Any adjuster',
                  searchable: true,
                  options: adjusters,
              } satisfies CrudFilterDef,
          ]),
    {
        key: 'created',
        label: 'Uploaded',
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

export default function EsxFileIndex({
    files,
    filters,
    publicAdjusters = NO_ADJUSTERS,
    canCreate,
    canView,
    canUpdate,
    canDelete,
    canRestore,
    canBulkDelete,
    canBulkRestore,
    canExport,
}: EsxFileIndexProps) {
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const table = useCrudTable({
        endpoint: esxFileUrl(),
        defaults: tableDefaultsFrom(filters),
    });
    const [pendingDelete, setPendingDelete] = useState<EsxFile | null>(null);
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

    const filterDefs = filtersFor(publicAdjusters);
    // This screen's own filter keys: the shared `tableErrorFrom` list does not
    // know them, and a refused one must not pass off the previous rows.
    const filterError =
        [...filterDefs.map((def) => def.key), 'date_from', 'date_to', 'uuids']
            .map((key) => errors?.[key])
            .find(Boolean) ?? null;
    const exportFormats: ExportFormat[] = canExport ? [...ESX_EXPORT_FORMATS] : [];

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

    const bulk = (action: 'bulk-delete' | 'bulk-restore', rows: EsxFile[]): void => {
        if (startWrite()) {
            router.post(
                esxFileUrl(undefined, `/${action}`),
                { uuids: rows.map((row) => row.uuid) },
                writeOptions(),
            );
        }
    };

    const restore = (row: EsxFile): void => {
        if (startWrite()) {
            router.patch(esxFileUrl(row.uuid, '/restore'), {}, writeOptions());
        }
    };

    const askDelete = (row: EsxFile): void => {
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
        router.delete(esxFileUrl(pendingDelete.uuid), {
            preserveScroll: true,
            ...interruptibleWriteHandlers(
                setDeleteError,
                `The ${ESX_FILES.singular} could not be deleted. Try again.`,
            ),
            onSuccess: () => {
                setRowRemoved(true);
                setPendingDelete(null);
            },
            onFinish: () => setDeletePending(false),
        });
    };

    const rowActions = (row: EsxFile): React.ReactNode => {
        const actions: DataTableRowAction[] = [];
        const deleted = isDeleted(row);
        // A write permission alone never lifts the limit: only the owner (or a manager) changes a file.
        const manageable = row.can_manage;

        if (canView) {
            actions.push({
                label: 'View',
                icon: <Eye className="size-4" aria-hidden="true" />,
                href: esxFileUrl(row.uuid),
            });

            // The server refuses a soft-deleted file's download.
            if (!deleted) {
                actions.push({
                    label: 'Download',
                    icon: <Download className="size-4" aria-hidden="true" />,
                    onClick: () => navigateTo(esxFileDownloadUrl(row)),
                });
            }
        }

        if (canUpdate && manageable && !deleted) {
            actions.push({
                label: 'Edit',
                icon: <Pencil className="size-4" aria-hidden="true" />,
                href: esxFileUrl(row.uuid, '/edit'),
            });
        }

        if (canRestore && manageable && deleted) {
            actions.push({
                label: 'Restore',
                icon: <RotateCcw className="size-4" aria-hidden="true" />,
                onClick: () => restore(row),
            });
        }

        if (canDelete && manageable && !deleted) {
            actions.push({
                label: 'Delete',
                icon: <Trash2 className="size-4" aria-hidden="true" />,
                destructive: true,
                onClick: () => askDelete(row),
            });
        }

        return <DataTableRowActions label={`Actions for ${row.file_name}`} actions={actions} />;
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
                    {files.total} {files.total === 1 ? 'file matches' : 'files match'} the current
                    view.{' '}
                    {filters.trashed
                        ? 'Showing deleted files only.'
                        : 'Deleted files are excluded.'}
                </p>

                <DataTableKit
                    {...table.kitProps}
                    page={files.current_page}
                    perPage={files.per_page}
                    columns={columnsFor(canView)}
                    data={files.data}
                    total={files.total}
                    loading={table.pending}
                    busy={deletePending || writePending}
                    title={ESX_FILES.title}
                    description={ESX_FILES.description}
                    searchPlaceholder="Search by file name…"
                    rowState={(row) => (isDeleted(row) ? 'deleted' : 'default')}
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
                    exportFormats={exportFormats}
                    exportHref={canExport ? table.exportUrl : undefined}
                    selectionLabel={(row) => row.file_name}
                    onBulkDelete={canBulkDelete ? (rows) => bulk('bulk-delete', rows) : undefined}
                    onBulkRestore={
                        canBulkRestore ? (rows) => bulk('bulk-restore', rows) : undefined
                    }
                    deleteDescription="Selected files are soft-deleted and can be restored later. Only the files you own are affected."
                    error={table.error}
                    actionError={writeError ?? tableErrorFrom(errors) ?? filterError}
                    onRetry={() => router.reload()}
                    emptyTitle={
                        table.hasActiveFilters
                            ? 'No ESX files match your filters'
                            : 'No ESX files yet'
                    }
                    emptyDescription={
                        table.hasActiveFilters
                            ? 'Try another search or remove a filter.'
                            : canCreate
                              ? 'Upload the first estimate.'
                              : 'Estimates shared with you appear here.'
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
                                render={<Link href={esxFileUrl(undefined, '/create')} />}
                                nativeButton={false}
                                className="h-9"
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                Upload ESX file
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
                title={`Delete ${ESX_FILES.singular}?`}
                description="The file is soft-deleted and can be restored later. Anyone it was shared with loses access until then."
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={deletePending}
                // A second write would cancel the one still in flight.
                confirmDisabled={writePending}
                error={deleteError}
                finalFocus={rowRemoved ? summaryRef : undefined}
                onConfirm={confirmDelete}
            >
                <p className={`text-sm ${MUTED}`}>{pendingDelete?.file_name}</p>
            </CrudDialog>
        </>
    );
}

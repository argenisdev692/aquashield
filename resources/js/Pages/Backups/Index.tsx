/**
 * Backups/Index — backup listing on the shared CRUD table kit.
 *
 * Filters, pagination and export all come from `useCrudTable`; bulk
 * quarantine/restore post to the module's JSON endpoints and reload the same
 * URL. Queuing a run goes through `Modules/Backups/hooks/useRunBackup` — the
 * page never touches the network itself (invariant 1) — and answers in place,
 * so the current view is never lost to a redirect.
 */
import { useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { Database, Eye, Package, TriangleAlert } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Tag } from '@/Components/ui/tag';
import {
    CrudDialog,
    CrudFilters,
    DataTableKit,
    DataTableRowActions,
    type CrudFilterDef,
    type ExportFormat,
    type SimpleColumn,
} from '@/Components/DataTable';
import AppLayout from '@/Layouts/AppLayout';
import { useBulkActions, useCrudTable } from '@/lib/crud-table';
import { formatUtcDateTime } from '@/lib/date';
import { tableErrorFrom } from '@/lib/table';
import { useVisitPending } from '@/lib/visits';
import { useRunBackup } from '@/Modules/Backups/hooks/useRunBackup';
import SavedViewsMenu from '@/Modules/SavedViews/components/SavedViewsMenu';
import { bulkDeleteError, bulkRestoreError } from './bulk-selection';

type BackupArchive = Modules.Backups.Data.BackupArchiveData;
type BackupFilter = Modules.Backups.Data.BackupFilterData;

type BackupPageProps = {
    rows: BackupArchive[];
    total: number;
    currentPage: number;
    perPage: number;
    lastPage: number;
    filters: BackupFilter;
    disks: string[];
    runStatus: Modules.Backups.Data.BackupRunStatusData;
    can: {
        create: boolean;
        delete: boolean;
        bulk_delete: boolean;
        restore: boolean;
        bulk_restore: boolean;
        download: boolean;
        export: boolean;
        view: boolean;
    };
    /** Inertia's shared 422 bag for a malformed table URL. */
    errors?: Record<string, string>;
};

/* Stable model input for TanStack Table v9 — see Users/Index.tsx. */
const backupColumns: SimpleColumn<BackupArchive>[] = [
    {
        accessorKey: 'filename',
        header: 'Archive',
        cell: ({ row }) => (
            <div className="flex min-w-0 items-center gap-2">
                <Package className="size-4 text-surface-400" aria-hidden="true" />
                <div className="min-w-0">
                    <p className="truncate font-mono text-sm font-medium text-surface-900 dark:text-surface-0">
                        {row.filename}
                    </p>
                    <div className="mt-1 flex flex-wrap items-center gap-1">
                        {row.is_newest && <Tag variant="default">Newest</Tag>}
                        {row.is_trashed && <Tag variant="warning">Quarantined</Tag>}
                    </div>
                </div>
            </div>
        ),
    },
    {
        accessorKey: 'disk',
        header: 'Disk',
        className: 'whitespace-nowrap',
        hideBelow: 'md',
    },
    {
        accessorKey: 'taken_at',
        header: 'Taken',
        align: 'right',
        width: 'w-44',
        className: 'whitespace-nowrap tabular-nums',
        hideBelow: 'sm',
        cell: ({ row }) => formatUtcDateTime(row.taken_at),
    },
    // Displayed as a human label; sorted by the numeric field the server allows.
    {
        accessorKey: 'size_human',
        sortKey: 'size_bytes',
        header: 'Size',
        align: 'right',
        width: 'w-24',
        className: 'whitespace-nowrap tabular-nums',
        hideBelow: 'xl',
    },
    {
        accessorKey: 'age_days',
        header: 'Age',
        sortable: false,
        align: 'right',
        width: 'w-20',
        className: 'whitespace-nowrap tabular-nums',
        hideBelow: 'xl',
        cell: ({ row }) => <span>{row.age_days === 0 ? 'Today' : `${row.age_days} d`}</span>,
    },
];

export default function BackupsIndex() {
    const page = usePage<BackupPageProps>();
    const { rows, total, disks, currentPage, can } = page.props;
    const visitsPending = useVisitPending();
    const table = useCrudTable({
        endpoint: '/backups',
        defaults: { sort: { field: 'taken_at', order: -1 } },
    });
    const tableValidationError = tableErrorFrom(page.props.errors);
    /*
     * The server defaults `status` to active when the URL carries no filter.
     * That default is not a user choice, but it must still be visible: without
     * this notice an empty active inventory reads as "no backups at all" while
     * quarantined archives exist behind the default.
     */
    const currentStatus = table.state.filters.status;
    const statusFiltered =
        currentStatus === undefined ||
        currentStatus === null ||
        currentStatus === '' ||
        currentStatus === 'active';
    const bulk = useBulkActions({
        deleteUrl: can.bulk_delete ? '/backups/bulk-delete' : undefined,
        restoreUrl: can.bulk_restore ? '/backups/bulk-restore' : undefined,
    });

    const [confirmRunOpen, setConfirmRunOpen] = useState(false);
    const [bulkSelectionError, setBulkSelectionError] = useState<string | null>(null);
    const {
        run,
        pending: runPending,
        polling: runPolling,
        status: runStatus,
        error: runError,
        reset: resetRun,
    } = useRunBackup();
    const runActive = runStatus === 'queued' || runStatus === 'running';
    const runSucceeded = runStatus === 'succeeded';
    const runFailed = runStatus === 'failed' || runStatus === 'skipped';

    /*
     * Every entry point resets the hook first. A late response from a dialog the
     * user already dismissed therefore cannot greet the next attempt with a
     * stale "queued" or "failed" message.
     */
    const openRunDialog = (): void => {
        if (!runPolling) {
            resetRun();
        }

        setConfirmRunOpen(true);
    };

    const filters: CrudFilterDef[] = [
        {
            key: 'status',
            label: 'Status',
            type: 'select',
            placeholder: 'Active',
            options: [
                { value: 'trashed', label: 'Quarantined' },
                { value: 'all', label: 'All (incl. quarantined)' },
            ],
        },
        {
            key: 'disk',
            label: 'Destination',
            type: 'select',
            placeholder: 'Any disk',
            options: disks.map((disk) => ({ value: disk, label: disk })),
        },
        { key: 'taken', label: 'Taken (UTC)', type: 'date-range', timeZone: 'UTC' },
    ];

    const exportFormats: ExportFormat[] = can.export ? ['csv', 'xlsx', 'pdf'] : [];

    const selectionLabel = (row: BackupArchive): string => `${row.filename} (${row.disk})`;

    const deleteSelected = (rows: BackupArchive[]): void => {
        const error = bulkDeleteError(rows);
        setBulkSelectionError(error);

        if (error === null) {
            bulk.deleteRows(rows);
        }
    };

    const restoreSelected = (rows: BackupArchive[]): void => {
        const error = bulkRestoreError(rows);
        setBulkSelectionError(error);

        if (error === null) {
            bulk.restoreRows(rows);
        }
    };

    const runBackupAction = can.create ? (
        <Button onClick={openRunDialog} disabled={visitsPending || runPending} className="h-9">
            <Database className="size-4" aria-hidden="true" />
            Run backup
        </Button>
    ) : null;

    const emptyActionContent = table.hasActiveFilters ? (
        <Button variant="outline" onClick={table.reset}>
            Clear filters
        </Button>
    ) : statusFiltered ? (
        <Button variant="outline" onClick={() => table.setFilter('status', 'all')}>
            Show all archives
        </Button>
    ) : can.create ? (
        <Button onClick={openRunDialog} variant="outline" disabled={visitsPending || runPending}>
            Run the first backup
        </Button>
    ) : null;

    return (
        <AppLayout title="Database backups">
            <Head title="Database backups" />

            {runFailed && !confirmRunOpen ? (
                <div
                    role="alert"
                    className="mb-4 flex flex-col gap-3 rounded-xl border border-aq-danger/40 bg-aq-danger/10 p-4 sm:flex-row sm:items-center"
                >
                    <TriangleAlert
                        className="h-5 w-5 shrink-0 text-aq-danger-strong"
                        aria-hidden="true"
                    />
                    <p className="min-w-0 flex-1 text-sm font-medium text-aq-danger-strong">
                        {runError ?? 'The last backup run did not complete.'}
                    </p>
                    <Button type="button" size="sm" variant="outline" onClick={openRunDialog}>
                        Run again
                    </Button>
                </div>
            ) : null}

            {statusFiltered ? (
                <div className="mb-4 flex flex-col gap-2 rounded-xl border border-aq-shell-line bg-surface-0 px-4 py-3 text-sm text-surface-600 shadow-sm sm:flex-row sm:items-center sm:justify-between dark:bg-surface-900 dark:text-surface-300">
                    <p>
                        <span className="font-medium text-surface-900 dark:text-surface-0">
                            Active archives only.
                        </span>{' '}
                        Quarantined archives are hidden by default.
                    </p>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => table.setFilter('status', 'all')}
                    >
                        Show all archives
                    </Button>
                </div>
            ) : null}

            <DataTableKit
                {...table.kitProps}
                page={currentPage}
                columns={backupColumns}
                data={rows}
                total={total}
                loading={visitsPending || bulk.processing || runPending}
                title="Database backups"
                description="Database-only dumps. Quarantine is reversible; the newest archive is protected."
                rowState={(row) => (row.is_trashed ? 'deleted' : 'default')}
                rowActions={
                    can.view
                        ? (row) => (
                              <DataTableRowActions
                                  label={`Actions for ${row.filename}`}
                                  actions={[
                                      {
                                          label: 'View',
                                          icon: <Eye className="size-4" aria-hidden="true" />,
                                          href: `/backups/${row.uuid}`,
                                      },
                                  ]}
                              />
                          )
                        : undefined
                }
                filterCount={table.activeFilterCount}
                hasActiveFilters={table.hasActiveFilters}
                filters={
                    <CrudFilters
                        defs={filters}
                        state={table.state}
                        onChange={table.setFilters}
                        disabled={visitsPending}
                    />
                }
                views={
                    <SavedViewsMenu resource="backups" state={table.state} onApply={table.apply} />
                }
                onResetFilters={table.reset}
                exportFormats={exportFormats}
                exportHref={can.export ? table.exportUrl : undefined}
                selectionLabel={selectionLabel}
                onBulkDelete={can.bulk_delete ? deleteSelected : undefined}
                onBulkRestore={can.bulk_restore ? restoreSelected : undefined}
                onSelectionChange={
                    can.bulk_delete || can.bulk_restore
                        ? () => setBulkSelectionError(null)
                        : undefined
                }
                deleteDescription="Quarantined archives can be restored until their retention window expires. This action is applied to every selected row."
                actionError={
                    bulkSelectionError ?? bulk.error ?? table.error ?? tableValidationError
                }
                actions={runBackupAction}
                emptyAction={emptyActionContent}
                emptyTitle={
                    statusFiltered && !table.hasActiveFilters ? 'No active archives' : undefined
                }
                emptyDescription={
                    statusFiltered && !table.hasActiveFilters
                        ? 'Quarantined archives are hidden by the active-only default. Use “Show all archives” to include them.'
                        : undefined
                }
            />

            <CrudDialog
                open={confirmRunOpen}
                onOpenChange={setConfirmRunOpen}
                title={
                    runSucceeded
                        ? 'Backup complete'
                        : runFailed
                          ? 'Backup not completed'
                          : runStatus === 'running'
                            ? 'Backup running'
                            : runActive
                              ? 'Backup queued'
                              : 'Run a database backup?'
                }
                description={
                    runSucceeded
                        ? 'The run finished and the archive list has been refreshed.'
                        : runFailed
                          ? 'The run ended without creating a new archive.'
                          : runStatus === 'running'
                            ? 'The database dump is running. This page updates when it finishes.'
                            : runActive
                              ? 'The dump is waiting for or running on a heavy-queue worker. Status refreshes automatically.'
                              : 'This queues a database-only dump and writes a new archive to the backup disk.'
                }
                confirmLabel="Run backup"
                confirmHidden={runActive || runSucceeded || runFailed}
                cancelLabel={runStatus === 'idle' ? 'Cancel' : 'Close'}
                onConfirm={() => {
                    void run();
                }}
                loading={runPending}
            >
                {runActive || runSucceeded ? (
                    <div role="status" className="flex flex-col gap-2">
                        <p className="text-sm text-surface-600 dark:text-surface-300">
                            {runSucceeded
                                ? 'The newest archive is now available in the list.'
                                : 'You can keep working while the run completes. Polling stops automatically at the terminal state.'}
                        </p>
                        {runError ? (
                            <p role="alert" className="text-sm font-medium text-destructive">
                                {runError}
                            </p>
                        ) : null}
                    </div>
                ) : runFailed ? (
                    <p role="alert" className="text-sm font-medium text-destructive">
                        {runError}
                    </p>
                ) : (
                    <div className="flex flex-col gap-2">
                        <p className="text-sm text-surface-600 dark:text-surface-300">
                            The newest archive is protected until the next successful run.
                            Quarantine stays reversible, and no existing archive is touched.
                        </p>
                        {runError ? (
                            <p role="alert" className="text-sm font-medium text-destructive">
                                {runError}
                            </p>
                        ) : null}
                    </div>
                )}
            </CrudDialog>
        </AppLayout>
    );
}

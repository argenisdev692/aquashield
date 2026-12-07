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

type ProjectType = Modules.Portfolios.Data.ProjectTypeData;

interface Props {
    projectTypes: Modules.Portfolios.Data.ProjectTypeCollectionData;
    filters: Modules.Portfolios.Data.ProjectTypeFilterData;
    serviceCategories: Shared.Application.DTOs.SelectOptionData[];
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

const columnsFor = (canView: boolean): SimpleColumn<ProjectType>[] => [
    {
        accessorKey: 'title',
        header: 'Project type',
        hidable: false,
        className: 'min-w-56 break-words',
        cell: ({ row }) => (
            <span className="flex flex-col items-start gap-1">
                {canView ? (
                    <Link href={`/project-types/${row.uuid}`} className={NAME_LINK}>
                        {row.title}
                    </Link>
                ) : (
                    <span className="font-medium text-surface-900 dark:text-surface-0">
                        {row.title}
                    </span>
                )}
                {row.deleted_at !== null ? <Tag variant="destructive">Deleted</Tag> : null}
            </span>
        ),
    },
    {
        accessorKey: 'service_category_name',
        header: 'Service category',
        sortKey: 'service_category',
        className: MUTED,
    },
    {
        accessorKey: 'description',
        header: 'Description',
        sortable: false,
        hideBelow: 'lg',
        className: `max-w-sm break-words ${MUTED}`,
        cell: ({ row }) => row.description ?? <NotSet />,
    },
    {
        accessorKey: 'created_at',
        header: 'Created',
        align: 'right',
        width: 'w-38',
        hideBelow: 'xl',
        className: `whitespace-nowrap tabular-nums ${MUTED}`,
        cell: ({ row }) => formatDateTime(row.created_at) || <NotSet />,
    },
];

export default function ProjectTypesIndex({
    projectTypes,
    filters,
    serviceCategories,
    canCreate,
    canView,
    canUpdate,
    canDelete,
    canRestore,
    canBulkDelete,
    canBulkRestore,
}: Props) {
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const table = useCrudTable({
        endpoint: '/project-types',
        defaults: tableDefaultsFrom(filters),
    });
    const [pendingDelete, setPendingDelete] = useState<ProjectType | null>(null);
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
            key: 'service_category',
            label: 'Service category',
            type: 'select',
            placeholder: 'All service categories',
            options: serviceCategories,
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

    const bulk = (action: 'bulk-delete' | 'bulk-restore', rows: ProjectType[]): void => {
        if (startWrite()) {
            router.post(
                `/project-types/${action}`,
                { uuids: rows.map((row) => row.uuid) },
                writeOptions(),
            );
        }
    };

    const restore = (row: ProjectType): void => {
        if (startWrite()) {
            router.patch(`/project-types/${row.uuid}/restore`, {}, writeOptions());
        }
    };

    const askDelete = (row: ProjectType): void => {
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
        router.delete(`/project-types/${pendingDelete.uuid}`, {
            preserveScroll: true,
            ...interruptibleWriteHandlers(
                setDeleteError,
                'The project type could not be deleted. Try again.',
            ),
            onSuccess: () => {
                setRowRemoved(true);
                setPendingDelete(null);
            },
            onFinish: () => setDeletePending(false),
        });
    };

    const rowActions = (row: ProjectType): React.ReactNode => {
        const actions: DataTableRowAction[] = [];
        const deleted = row.deleted_at !== null;

        if (canView) {
            actions.push({
                label: 'View',
                icon: <Eye className="size-4" aria-hidden="true" />,
                href: `/project-types/${row.uuid}`,
            });
        }

        if (canUpdate && !deleted) {
            actions.push({
                label: 'Edit',
                icon: <Pencil className="size-4" aria-hidden="true" />,
                href: `/project-types/${row.uuid}/edit`,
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

        return <DataTableRowActions label={`Actions for ${row.title}`} actions={actions} />;
    };

    return (
        <AppLayout title="Project types">
            <Head title="Project types" />

            <div className="flex flex-col gap-4">
                <p
                    ref={summaryRef}
                    role="status"
                    tabIndex={-1}
                    className={`rounded-sm text-sm transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none ${MUTED}`}
                >
                    {projectTypes.total}{' '}
                    {projectTypes.total === 1 ? 'project type matches' : 'project types match'} the
                    current view.{' '}
                    {filters.trashed
                        ? 'Showing deleted project types only.'
                        : 'Deleted project types are excluded.'}
                </p>

                <DataTableKit
                    {...table.kitProps}
                    page={projectTypes.current_page}
                    perPage={projectTypes.per_page}
                    columns={columns}
                    data={projectTypes.data}
                    total={projectTypes.total}
                    loading={table.pending}
                    busy={deletePending || writePending}
                    title="All project types"
                    description="The kinds of job a portfolio shows, under a service category."
                    searchPlaceholder="Search project types…"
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
                    selectionLabel={(row) => row.title}
                    onBulkDelete={canBulkDelete ? (rows) => bulk('bulk-delete', rows) : undefined}
                    onBulkRestore={
                        canBulkRestore ? (rows) => bulk('bulk-restore', rows) : undefined
                    }
                    deleteDescription="Selected project types are soft-deleted and can be restored later. One that still has portfolios is refused."
                    error={table.error}
                    // `service_category` is this screen's own filter key; the shared list does not know it.
                    actionError={
                        writeError ??
                        tableErrorFrom(errors) ??
                        errors?.uuids ??
                        errors?.service_category ??
                        errors?.trashed ??
                        null
                    }
                    onRetry={() => router.reload()}
                    emptyTitle={
                        table.hasActiveFilters
                            ? 'No project types match your filters'
                            : 'No project types yet'
                    }
                    emptyDescription={
                        table.hasActiveFilters
                            ? 'Try another search or remove a filter.'
                            : 'Create the first project type.'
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
                                render={<Link href="/project-types/create" />}
                                nativeButton={false}
                                className="h-9"
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                Add project type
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
                title="Delete project type?"
                description="The project type is soft-deleted and can be restored later. It is refused while portfolios still use it."
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={deletePending}
                // A second write would cancel the one still in flight.
                confirmDisabled={writePending}
                error={deleteError}
                finalFocus={rowRemoved ? summaryRef : undefined}
                onConfirm={confirmDelete}
            >
                <p className={`text-sm ${MUTED}`}>{pendingDelete?.title}</p>
            </CrudDialog>
        </AppLayout>
    );
}

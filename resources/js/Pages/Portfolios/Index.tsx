import { Head, Link, router, usePage } from '@inertiajs/react';
import { Eye, Image as ImageIcon, Pencil, Plus, RotateCcw, Trash2 } from 'lucide-react';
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

type Portfolio = Modules.Portfolios.Data.PortfolioData;
type Option = Shared.Application.DTOs.SelectOptionData;

interface Props {
    portfolios: Modules.Portfolios.Data.PortfolioCollectionData;
    filters: Modules.Portfolios.Data.PortfolioFilterData;
    projectTypes: Option[];
    statuses: Option[];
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

/** The cover, or a placeholder: the row keeps its height either way. */
function Cover({ url }: { url: string | null }) {
    return (
        <span className="flex h-9 w-12 shrink-0 items-center justify-center overflow-hidden rounded-sm bg-surface-100 dark:bg-surface-800">
            {url === null ? (
                <ImageIcon
                    className="size-4 text-surface-600 dark:text-surface-300"
                    aria-hidden="true"
                />
            ) : (
                <img
                    src={url}
                    alt=""
                    width={48}
                    height={36}
                    loading="lazy"
                    decoding="async"
                    className="size-full object-cover"
                />
            )}
        </span>
    );
}

const columnsFor = (canView: boolean, statuses: Option[]): SimpleColumn<Portfolio>[] => [
    {
        accessorKey: 'title',
        header: 'Portfolio',
        hidable: false,
        className: 'min-w-64 break-words',
        cell: ({ row }) => (
            <span className="flex items-center gap-3">
                <Cover url={row.cover_url} />
                <span className="flex min-w-0 flex-col items-start gap-1">
                    {canView ? (
                        <Link href={`/portfolios/${row.uuid}`} className={NAME_LINK}>
                            {row.title}
                        </Link>
                    ) : (
                        <span className="font-medium text-surface-900 dark:text-surface-0">
                            {row.title}
                        </span>
                    )}
                    {row.deleted_at !== null ? <Tag variant="destructive">Deleted</Tag> : null}
                </span>
            </span>
        ),
    },
    {
        accessorKey: 'project_type_title',
        header: 'Project type',
        sortable: false,
        hideBelow: 'md',
        className: MUTED,
        cell: ({ row }) => row.project_type_title ?? <NotSet />,
    },
    {
        accessorKey: 'status',
        header: 'Status',
        width: 'w-28',
        cell: ({ row }) => (
            <Tag variant={row.status === 'active' ? 'success' : 'outline'}>
                {statuses.find((status) => status.value === row.status)?.label ?? row.status}
            </Tag>
        ),
    },
    {
        accessorKey: 'images_count',
        header: 'Images',
        sortable: false,
        align: 'right',
        width: 'w-24',
        hideBelow: 'sm',
        className: 'tabular-nums',
    },
    {
        accessorKey: 'created_at',
        header: 'Created',
        align: 'right',
        width: 'w-38',
        hideBelow: 'lg',
        className: `whitespace-nowrap tabular-nums ${MUTED}`,
        cell: ({ row }) => formatDateTime(row.created_at) || <NotSet />,
    },
];

export default function PortfoliosIndex({
    portfolios,
    filters,
    projectTypes,
    statuses,
    canCreate,
    canView,
    canUpdate,
    canDelete,
    canRestore,
    canBulkDelete,
    canBulkRestore,
}: Props) {
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const table = useCrudTable({ endpoint: '/portfolios', defaults: tableDefaultsFrom(filters) });
    const [pendingDelete, setPendingDelete] = useState<Portfolio | null>(null);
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

    const columns = columnsFor(canView, statuses);
    const filterDefs: CrudFilterDef[] = [
        {
            key: 'status',
            label: 'Status',
            type: 'select',
            placeholder: 'Any status',
            options: statuses,
        },
        {
            key: 'project_type',
            label: 'Project type',
            type: 'select',
            placeholder: 'All project types',
            searchable: true,
            options: projectTypes,
        },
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

    const bulk = (action: 'bulk-delete' | 'bulk-restore', rows: Portfolio[]): void => {
        if (startWrite()) {
            router.post(
                `/portfolios/${action}`,
                { uuids: rows.map((row) => row.uuid) },
                writeOptions(),
            );
        }
    };

    const restore = (row: Portfolio): void => {
        if (startWrite()) {
            router.patch(`/portfolios/${row.uuid}/restore`, {}, writeOptions());
        }
    };

    const askDelete = (row: Portfolio): void => {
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
        router.delete(`/portfolios/${pendingDelete.uuid}`, {
            preserveScroll: true,
            ...interruptibleWriteHandlers(
                setDeleteError,
                'The portfolio could not be deleted. Try again.',
            ),
            onSuccess: () => {
                setRowRemoved(true);
                setPendingDelete(null);
            },
            onFinish: () => setDeletePending(false),
        });
    };

    const rowActions = (row: Portfolio): React.ReactNode => {
        const actions: DataTableRowAction[] = [];
        const deleted = row.deleted_at !== null;

        if (canView) {
            actions.push({
                label: 'View',
                icon: <Eye className="size-4" aria-hidden="true" />,
                href: `/portfolios/${row.uuid}`,
            });
        }

        if (canUpdate && !deleted) {
            actions.push({
                label: 'Edit',
                icon: <Pencil className="size-4" aria-hidden="true" />,
                href: `/portfolios/${row.uuid}/edit`,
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
        <AppLayout title="Portfolios">
            <Head title="Portfolios" />

            <div className="flex flex-col gap-4">
                <p
                    ref={summaryRef}
                    role="status"
                    tabIndex={-1}
                    className={`rounded-sm text-sm transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none ${MUTED}`}
                >
                    {portfolios.total}{' '}
                    {portfolios.total === 1 ? 'portfolio matches' : 'portfolios match'} the current
                    view.{' '}
                    {filters.trashed
                        ? 'Showing deleted portfolios only.'
                        : 'Deleted portfolios are excluded.'}
                </p>

                <DataTableKit
                    {...table.kitProps}
                    page={portfolios.current_page}
                    perPage={portfolios.per_page}
                    columns={columns}
                    data={portfolios.data}
                    total={portfolios.total}
                    loading={table.pending}
                    busy={deletePending || writePending}
                    title="All portfolios"
                    description="Finished work shown to customers, with its photo gallery."
                    searchPlaceholder="Search portfolios…"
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
                    deleteDescription="Selected portfolios are soft-deleted with their images and can be restored later."
                    error={table.error}
                    // These are this screen's own filter keys; the shared list does not know them.
                    actionError={
                        writeError ??
                        tableErrorFrom(errors) ??
                        errors?.uuids ??
                        errors?.status ??
                        errors?.project_type ??
                        errors?.created_from ??
                        errors?.created_to ??
                        errors?.trashed ??
                        null
                    }
                    onRetry={() => router.reload()}
                    emptyTitle={
                        table.hasActiveFilters
                            ? 'No portfolios match your filters'
                            : 'No portfolios yet'
                    }
                    emptyDescription={
                        table.hasActiveFilters
                            ? 'Try another search or remove a filter.'
                            : 'Create the first portfolio.'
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
                                render={<Link href="/portfolios/create" />}
                                nativeButton={false}
                                className="h-9"
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                Add portfolio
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
                title="Delete portfolio?"
                description="The portfolio is soft-deleted with its images and can be restored later."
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

import { Link, router, usePage } from '@inertiajs/react';
import { Download, Eye, FileText, Pencil, Plus, RotateCcw, Trash2 } from 'lucide-react';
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
import { interruptibleWriteHandlers } from '@/lib/inertia-errors';
import { tableDefaultsFrom, tableErrorFrom } from '@/lib/table';
import {
    isHtmlTemplate,
    templateDownloadUrl,
    templatePdfUrl,
    templateUrl,
    TEMPLATE_EXPORT_FORMATS,
    type Template,
    type TemplateDefinition,
} from '../definitions';

type Option = Shared.Application.DTOs.SelectOptionData;

export interface TemplateIndexProps {
    templates: Modules.DocumentTemplates.Data.DocumentTemplateCollectionData;
    filters: Modules.DocumentTemplates.Data.DocumentTemplateFilterData;
    /** The distinct types in use, for the type filter. */
    types: string[];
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

const NAME_LINK =
    'rounded-sm font-medium text-surface-900 underline-offset-2 transition-colors duration-150 hover:text-aq-accent hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:text-surface-0';

/** A signed-link redirect: a full navigation, because an Inertia visit would fetch it as XHR. */
const navigateTo = (url: string): void => window.location.assign(url);

function columnsFor(definition: TemplateDefinition, canView: boolean): SimpleColumn<Template>[] {
    const owner = definition.owner;

    return [
        {
            accessorKey: 'template_name',
            header: 'Name',
            hidable: false,
            className: 'min-w-56 break-words',
            cell: ({ row }) => (
                <span className="flex min-w-0 flex-col items-start gap-1">
                    {canView ? (
                        <Link href={templateUrl(definition, row.uuid)} className={NAME_LINK}>
                            {row.template_name}
                        </Link>
                    ) : (
                        <span className="font-medium text-surface-900 dark:text-surface-0">
                            {row.template_name}
                        </span>
                    )}
                    {row.template_description === null ? null : (
                        <span className={`line-clamp-1 text-xs ${MUTED}`}>
                            {row.template_description}
                        </span>
                    )}
                    {row.deleted_at !== null ? <Tag variant="destructive">Deleted</Tag> : null}
                </span>
            ),
        },
        {
            accessorKey: 'template_type',
            header: 'Type',
            className: `max-w-48 truncate ${MUTED}`,
        },
        ...(owner === null
            ? []
            : [
                  {
                      accessorKey: owner.filterKey,
                      header: owner.label,
                      sortable: false,
                      className: `max-w-56 truncate ${MUTED}`,
                      cell: ({ row }: { row: Template }) => owner.of(row)?.label ?? <NotSet />,
                  } satisfies SimpleColumn<Template>,
              ]),
        {
            accessorKey: 'file_name',
            header: 'File',
            sortable: false,
            hideBelow: 'md',
            className: 'max-w-56',
            cell: ({ row }) => (
                <span className="flex min-w-0 items-center gap-2">
                    <Tag variant="outline">{row.file_extension}</Tag>
                    <span className={`truncate ${MUTED}`} title={row.file_name}>
                        {row.file_name}
                    </span>
                </span>
            ),
        },
        {
            accessorKey: 'uploaded_by_name',
            header: 'Uploaded by',
            sortable: false,
            hideBelow: 'xl',
            className: MUTED,
            cell: ({ row }) => row.uploaded_by_name ?? <NotSet />,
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
}

const filtersFor = (
    definition: TemplateDefinition,
    types: readonly string[],
    owners: readonly Option[],
): CrudFilterDef[] => [
    {
        key: 'type',
        label: 'Type',
        type: 'select',
        placeholder: 'All types',
        searchable: true,
        options: types.map((type) => ({ value: type, label: type })),
    },
    // An adjuster who only sees their own document is given no list of the others.
    ...(definition.owner === null || owners.length === 0
        ? []
        : [
              {
                  key: definition.owner.filterKey,
                  label: definition.owner.label,
                  type: 'select',
                  placeholder: `Any ${definition.owner.label.toLowerCase()}`,
                  searchable: true,
                  options: owners,
              } satisfies CrudFilterDef,
          ]),
    {
        key: 'created',
        label: 'Created',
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

export default function TemplateIndex({
    definition,
    templates,
    filters,
    types,
    owners,
    canCreate,
    canView,
    canUpdate,
    canDelete,
    canRestore,
    canBulkDelete,
    canBulkRestore,
    canExport,
}: TemplateIndexProps & {
    definition: TemplateDefinition;
    /** The alliance companies or public adjusters this kind is assigned to. */
    owners: readonly Option[];
}) {
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const table = useCrudTable({
        endpoint: templateUrl(definition),
        defaults: tableDefaultsFrom(filters),
    });
    const [pendingDelete, setPendingDelete] = useState<Template | null>(null);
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

    const filterDefs = filtersFor(definition, types, owners);
    // This screen's own filter keys: the shared `tableErrorFrom` list does not
    // know them, and a refused one must not pass off the previous rows.
    const filterError =
        [...filterDefs.map((def) => def.key), 'date_from', 'date_to', 'uuids']
            .map((key) => errors?.[key])
            .find(Boolean) ?? null;
    const exportFormats: ExportFormat[] = canExport ? [...TEMPLATE_EXPORT_FORMATS] : [];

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

    const bulk = (action: 'bulk-delete' | 'bulk-restore', rows: Template[]): void => {
        if (startWrite()) {
            router.post(
                templateUrl(definition, undefined, `/${action}`),
                { uuids: rows.map((row) => row.uuid) },
                writeOptions(),
            );
        }
    };

    const restore = (row: Template): void => {
        if (startWrite()) {
            router.patch(templateUrl(definition, row.uuid, '/restore'), {}, writeOptions());
        }
    };

    const askDelete = (row: Template): void => {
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
        router.delete(templateUrl(definition, pendingDelete.uuid), {
            preserveScroll: true,
            ...interruptibleWriteHandlers(
                setDeleteError,
                `The ${definition.singular} could not be deleted. Try again.`,
            ),
            onSuccess: () => {
                setRowRemoved(true);
                setPendingDelete(null);
            },
            onFinish: () => setDeletePending(false),
        });
    };

    const rowActions = (row: Template): React.ReactNode => {
        const actions: DataTableRowAction[] = [];
        const deleted = row.deleted_at !== null;

        if (canView) {
            actions.push({
                label: 'View',
                icon: <Eye className="size-4" aria-hidden="true" />,
                href: templateUrl(definition, row.uuid),
            });

            // The server refuses a soft-deleted template's file.
            if (!deleted) {
                actions.push({
                    label: 'Download',
                    icon: <Download className="size-4" aria-hidden="true" />,
                    onClick: () => navigateTo(templateDownloadUrl(definition, row)),
                });

                if (isHtmlTemplate(row)) {
                    actions.push({
                        label: 'Open as PDF',
                        icon: <FileText className="size-4" aria-hidden="true" />,
                        onClick: () =>
                            window.open(templatePdfUrl(definition, row), '_blank', 'noopener'),
                    });
                }
            }
        }

        if (canUpdate && !deleted) {
            actions.push({
                label: 'Edit',
                icon: <Pencil className="size-4" aria-hidden="true" />,
                href: templateUrl(definition, row.uuid, '/edit'),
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

        return <DataTableRowActions label={`Actions for ${row.template_name}`} actions={actions} />;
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
                    {templates.total}{' '}
                    {templates.total === 1 ? 'template matches' : 'templates match'} the current
                    view.{' '}
                    {filters.trashed
                        ? 'Showing deleted templates only.'
                        : 'Deleted templates are excluded.'}
                </p>

                <DataTableKit
                    {...table.kitProps}
                    page={templates.current_page}
                    perPage={templates.per_page}
                    columns={columnsFor(definition, canView)}
                    data={templates.data}
                    total={templates.total}
                    loading={table.pending}
                    busy={deletePending || writePending}
                    title={`All ${definition.title.toLowerCase()}`}
                    description={definition.description}
                    searchPlaceholder="Search name, description or type…"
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
                    exportFormats={exportFormats}
                    exportHref={canExport ? table.exportUrl : undefined}
                    selectionLabel={(row) => row.template_name}
                    onBulkDelete={canBulkDelete ? (rows) => bulk('bulk-delete', rows) : undefined}
                    onBulkRestore={
                        canBulkRestore ? (rows) => bulk('bulk-restore', rows) : undefined
                    }
                    deleteDescription="Selected templates are soft-deleted and can be restored later. Their files are kept."
                    error={table.error}
                    actionError={writeError ?? tableErrorFrom(errors) ?? filterError}
                    onRetry={() => router.reload()}
                    emptyTitle={
                        table.hasActiveFilters
                            ? `No ${definition.title.toLowerCase()} match your filters`
                            : `No ${definition.title.toLowerCase()} yet`
                    }
                    emptyDescription={
                        table.hasActiveFilters
                            ? 'Try another search or remove a filter.'
                            : `Upload the first ${definition.singular}.`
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
                                render={
                                    <Link href={templateUrl(definition, undefined, '/create')} />
                                }
                                nativeButton={false}
                                className="h-9"
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                Add {definition.singular}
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
                title={`Delete ${definition.singular}?`}
                description="The template is soft-deleted and can be restored later. Its file is kept."
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={deletePending}
                // A second write would cancel the one still in flight.
                confirmDisabled={writePending}
                error={deleteError}
                finalFocus={rowRemoved ? summaryRef : undefined}
                onConfirm={confirmDelete}
            >
                <p className={`text-sm ${MUTED}`}>{pendingDelete?.template_name}</p>
            </CrudDialog>
        </>
    );
}

/** The contact form inbox on the shared table kit. The URL owns the table state. */
import { Head, router, usePage } from '@inertiajs/react';
import { Eye, Mail, MailOpen, RotateCcw, Trash2 } from 'lucide-react';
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
import AppLayout from '@/Layouts/AppLayout';
import { useCrudTable } from '@/lib/crud-table';
import { formatDateTime } from '@/lib/date';
import { tableDefaultsFrom, tableErrorFrom } from '@/lib/table';
import { cn } from '@/lib/utils';
import { useContactSupportActions } from '@/Modules/ContactSupport/hooks/useContactSupportActions';

type ContactMessage = Modules.ContactSupport.Data.ContactSupportData;

type ContactSupportIndexProps = {
    messages: Modules.ContactSupport.Data.ContactSupportCollectionData;
    filters: Modules.ContactSupport.Data.ContactSupportFilterData;
    canView: boolean;
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
    canBulkDelete: boolean;
    canBulkRestore: boolean;
    /** Inertia's shared validation bag for a malformed table URL. */
    errors?: Record<string, string>;
};

const columns: SimpleColumn<ContactMessage>[] = [
    {
        accessorKey: 'full_name',
        header: 'From',
        sortKey: 'last_name',
        hidable: false,
        className: 'max-w-56',
        cell: ({ row }): React.ReactNode => (
            <span className="flex min-w-0 flex-col">
                <span
                    className={cn(
                        'truncate text-surface-900 dark:text-surface-0',
                        row.is_read ? 'font-medium' : 'font-bold',
                    )}
                >
                    {row.full_name}
                </span>
                <span className="truncate text-xs text-surface-600 dark:text-surface-300">
                    {row.email}
                </span>
                {/* The subject column is hidden on a phone. */}
                <span className="truncate text-xs sm:hidden">{row.subject}</span>
                {row.deleted_at !== null ? <Tag variant="destructive">Deleted</Tag> : null}
            </span>
        ),
    },
    {
        accessorKey: 'subject',
        header: 'Subject',
        className: 'max-w-80',
        hideBelow: 'sm',
        cell: ({ row }): React.ReactNode => (
            <span
                className={cn('block truncate', !row.is_read && 'font-semibold')}
                title={row.subject}
            >
                {row.subject}
            </span>
        ),
    },
    {
        accessorKey: 'is_read',
        header: 'Status',
        sortable: false,
        className: 'whitespace-nowrap',
        cell: ({ row }): React.ReactNode => (
            <Tag variant={row.is_read ? 'default' : 'warning'}>
                {row.is_read ? 'Read' : 'Unread'}
            </Tag>
        ),
    },
    {
        accessorKey: 'created_at',
        header: 'Received',
        align: 'right',
        width: 'w-38',
        className: 'whitespace-nowrap tabular-nums text-surface-600 dark:text-surface-300',
        cell: ({ row }): React.ReactNode => formatDateTime(row.created_at) || '—',
    },
];

const filterDefs: CrudFilterDef[] = [
    {
        key: 'status',
        label: 'Status',
        type: 'select',
        placeholder: 'Any status',
        options: [
            { value: 'unread', label: 'Unread' },
            { value: 'read', label: 'Read' },
        ],
    },
    {
        key: 'trashed',
        label: 'Records',
        type: 'select',
        placeholder: 'Active only',
        options: [{ value: '1', label: 'Deleted only' }],
    },
];

export default function ContactSupportIndex() {
    const page = usePage<ContactSupportIndexProps>();
    const {
        messages,
        filters,
        canView,
        canUpdate,
        canDelete,
        canRestore,
        canBulkDelete,
        canBulkRestore,
    } = page.props;

    const table = useCrudTable({
        endpoint: '/contact-supports',
        defaults: tableDefaultsFrom(filters),
    });
    const actions = useContactSupportActions();

    const uuidsOf = (rows: ContactMessage[]): string[] => rows.map((row) => row.uuid);

    const actionsFor = (row: ContactMessage): DataTableRowAction[] => {
        const live = row.deleted_at === null;
        const list: DataTableRowAction[] = [];

        if (canView) {
            list.push({
                label: 'View',
                icon: <Eye className="size-4" aria-hidden="true" />,
                href: `/contact-supports/${row.uuid}`,
            });
        }

        if (canUpdate && live) {
            const Icon = row.is_read ? Mail : MailOpen;
            list.push({
                label: row.is_read ? 'Mark as unread' : 'Mark as read',
                icon: <Icon className="size-4" aria-hidden="true" />,
                onClick: () => actions.markRead(row.uuid, !row.is_read),
            });
        }

        if (canRestore && !live) {
            list.push({
                label: 'Restore',
                icon: <RotateCcw className="size-4" aria-hidden="true" />,
                onClick: () => actions.restore(row.uuid),
            });
        }

        if (canDelete && live) {
            list.push({
                label: 'Delete',
                icon: <Trash2 className="size-4" aria-hidden="true" />,
                destructive: true,
                onClick: () => actions.askDelete(row),
            });
        }

        return list;
    };

    return (
        <AppLayout title="Contact inbox">
            <Head title="Contact inbox" />

            <div className="flex flex-col gap-4">
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    {messages.total} {messages.total === 1 ? 'message matches' : 'messages match'}{' '}
                    the current view.{' '}
                    {filters.trashed
                        ? 'Showing deleted messages only.'
                        : 'Deleted messages are excluded.'}
                </p>

                <DataTableKit
                    {...table.kitProps}
                    page={messages.current_page}
                    perPage={messages.per_page}
                    columns={columns}
                    data={messages.data}
                    total={messages.total}
                    loading={table.pending}
                    busy={actions.busy || actions.deletePending}
                    title="Messages"
                    description="Sent through the public contact form."
                    searchPlaceholder="Search name, email or subject…"
                    rowState={(row) => (row.deleted_at !== null ? 'deleted' : 'default')}
                    rowActions={(row) => (
                        <DataTableRowActions
                            label={`Actions for the message from ${row.full_name}`}
                            actions={actionsFor(row)}
                        />
                    )}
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
                    selectionLabel={(row) => `${row.full_name}: ${row.subject}`}
                    onBulkDelete={
                        canBulkDelete ? (rows) => actions.bulkDelete(uuidsOf(rows)) : undefined
                    }
                    onBulkRestore={
                        canBulkRestore ? (rows) => actions.bulkRestore(uuidsOf(rows)) : undefined
                    }
                    deleteDescription="Selected messages are soft-deleted and can be restored later."
                    error={table.error}
                    actionError={actions.actionError ?? tableErrorFrom(page.props.errors)}
                    onRetry={() => router.reload()}
                    emptyTitle={
                        table.hasActiveFilters
                            ? 'No messages match your filters'
                            : 'No messages yet'
                    }
                    emptyDescription={
                        table.hasActiveFilters
                            ? 'Try another search or remove a filter.'
                            : 'Messages sent through the contact form appear here.'
                    }
                    emptyAction={
                        table.hasActiveFilters ? (
                            <Button variant="outline" size="lg" onClick={table.reset}>
                                Clear all filters
                            </Button>
                        ) : null
                    }
                />
            </div>

            <CrudDialog
                open={actions.pendingDelete !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        actions.cancelDelete();
                    }
                }}
                title="Delete this message?"
                description="The message is soft-deleted and can be restored later."
                confirmLabel="Delete message"
                confirmVariant="destructive"
                loading={actions.deletePending}
                error={actions.deleteError}
                onConfirm={actions.confirmDelete}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    From {actions.pendingDelete?.full_name}
                </p>
            </CrudDialog>
        </AppLayout>
    );
}

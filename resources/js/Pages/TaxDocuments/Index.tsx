import { Head, Link, router, usePage } from '@inertiajs/react';
import { Eye, Plus } from 'lucide-react';
import { useState } from 'react';
import {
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
import { formatIsoDate } from '@/lib/date';
import { tableErrorFrom } from '@/lib/table';
import {
    PAYEE_KIND_LABEL,
    PAYEE_KINDS,
    payeeUrl,
    TAX_DOCUMENTS_PATH,
    type Payee,
} from '@/Modules/TaxDocuments/definitions';
import NewPayeeDialog from './components/NewPayeeDialog';

interface IndexProps {
    payees: Modules.TaxDocuments.Data.TaxPayeeCollectionData;
    filters: Modules.TaxDocuments.Data.TaxPayeeFilterData;
    companyPayeeExists: boolean;
    canCreate: boolean;
    canView: boolean;
}

const TITLE = 'Tax documents';
const MUTED = 'text-surface-600 dark:text-surface-300';

const NAME_LINK =
    'rounded-sm font-medium text-surface-900 underline-offset-2 transition-colors duration-150 hover:text-aq-accent hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:text-surface-0';

const FILTERS: CrudFilterDef[] = [
    {
        key: 'kind',
        label: 'Kind',
        type: 'select',
        placeholder: 'All kinds',
        options: PAYEE_KINDS.map((kind) => ({ value: kind.value, label: kind.label })),
    },
];

function columnsFor(canView: boolean): SimpleColumn<Payee>[] {
    return [
        {
            accessorKey: 'display_name',
            header: 'Payee',
            hidable: false,
            sortable: false,
            className: 'min-w-56 break-words',
            cell: ({ row }) =>
                canView ? (
                    <Link href={payeeUrl(row.uuid)} className={NAME_LINK}>
                        {row.display_name}
                    </Link>
                ) : (
                    <span className="font-medium text-surface-900 dark:text-surface-0">
                        {row.display_name}
                    </span>
                ),
        },
        {
            accessorKey: 'kind',
            header: 'Kind',
            sortable: false,
            cell: ({ row }) => <Tag variant="outline">{PAYEE_KIND_LABEL[row.kind]}</Tag>,
        },
        {
            accessorKey: 'current_form',
            header: 'Signed W-9',
            sortable: false,
            className: MUTED,
            cell: ({ row }) =>
                row.current_form === null
                    ? 'None signed yet'
                    : `Version ${row.current_form.version}, ${formatIsoDate(row.current_form.signed_on)}`,
        },
    ];
}

export default function TaxDocumentsIndex({
    payees,
    filters,
    companyPayeeExists,
    canCreate,
    canView,
}: IndexProps) {
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const table = useCrudTable({
        endpoint: TAX_DOCUMENTS_PATH,
        defaults: { perPage: filters.per_page },
    });
    const [newOpen, setNewOpen] = useState(false);
    // Each opening starts from an empty form.
    const [newKey, setNewKey] = useState(0);

    // `kind` is also a field of the add dialog: while it is open, that error is the dialog's.
    const filterError = newOpen ? null : (errors?.kind ?? null);

    const rowActions = (row: Payee): React.ReactNode => {
        const actions: DataTableRowAction[] = canView
            ? [
                  {
                      label: 'View',
                      icon: <Eye className="size-4" aria-hidden="true" />,
                      href: payeeUrl(row.uuid),
                  },
              ]
            : [];

        return <DataTableRowActions label={`Actions for ${row.display_name}`} actions={actions} />;
    };

    return (
        <AppLayout
            title={TITLE}
            subtitle="Form W-9 for AquaShield, vendors and individuals. Each correction is a new version."
        >
            <Head title={TITLE} />

            <div className="flex flex-col gap-4">
                <p role="status" className={`text-sm ${MUTED}`}>
                    {payees.total} {payees.total === 1 ? 'payee matches' : 'payees match'} the
                    current view.
                </p>

                <DataTableKit
                    {...table.kitProps}
                    page={payees.current_page}
                    perPage={payees.per_page}
                    columns={columnsFor(canView)}
                    data={payees.data}
                    total={payees.total}
                    loading={table.pending}
                    title="All payees"
                    description="Who has given us a W-9, and who still has to."
                    searchPlaceholder="Search by name…"
                    rowActions={rowActions}
                    filterCount={table.activeFilterCount}
                    hasActiveFilters={table.hasActiveFilters}
                    filters={
                        <CrudFilters
                            defs={FILTERS}
                            state={table.state}
                            onChange={table.setFilters}
                            disabled={table.pending}
                        />
                    }
                    onResetFilters={table.reset}
                    error={table.error}
                    actionError={tableErrorFrom(errors) ?? filterError}
                    onRetry={() => router.reload()}
                    emptyTitle={
                        table.hasActiveFilters ? 'No payees match your filters' : 'No payees yet'
                    }
                    emptyDescription={
                        table.hasActiveFilters
                            ? 'Try another search or remove a filter.'
                            : 'Add AquaShield first, then the vendors and people we pay.'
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
                                type="button"
                                className="h-9"
                                onClick={() => {
                                    setNewKey((key) => key + 1);
                                    setNewOpen(true);
                                }}
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                Add payee
                            </Button>
                        ) : null
                    }
                />
            </div>

            {canCreate ? (
                <NewPayeeDialog
                    key={newKey}
                    open={newOpen}
                    onOpenChange={setNewOpen}
                    companyPayeeExists={companyPayeeExists}
                />
            ) : null}
        </AppLayout>
    );
}

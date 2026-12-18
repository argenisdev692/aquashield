import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Loader2, Pencil, RotateCcw, Trash2 } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import NotSet from '@/Components/NotSet';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import { formatDateTime, formatIsoDate } from '@/lib/date';
import { interruptibleWriteHandlers } from '@/lib/inertia-errors';
import { formatPhoneDisplay } from '@/lib/phone';
import {
    catalogName,
    optionLabel,
    type CatalogDefinition,
    type CatalogField,
    type CatalogRecord,
} from '../definitions';
import ColorBadge from '@/Components/ColorBadge';

export interface CatalogShowProps {
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
}

const LINK_CLASS =
    'text-aq-accent-text break-all underline underline-offset-2 transition-opacity duration-150 hover:opacity-80 motion-reduce:transition-none';

/** Only `http(s)` becomes a link: the server allowlists it, this re-checks. */
function fieldValue(field: CatalogField, value: string | null | undefined): React.ReactNode {
    if (value === null || value === undefined || value === '') {
        return <NotSet />;
    }

    switch (field.kind) {
        case 'phone':
            return (
                <a href={`tel:${value}`} className={LINK_CLASS}>
                    {formatPhoneDisplay(value)}
                </a>
            );
        case 'email':
            return (
                <a href={`mailto:${value}`} className={LINK_CLASS}>
                    {value}
                </a>
            );
        case 'url':
            return /^https?:\/\//i.test(value) ? (
                <a href={value} target="_blank" rel="noopener noreferrer" className={LINK_CLASS}>
                    {value}
                </a>
            ) : (
                value
            );
        case 'select':
            return optionLabel(field, value);
        case 'date':
            return formatIsoDate(value) || <NotSet />;
        case 'color':
            return <ColorBadge color={value}>{value}</ColorBadge>;
        default:
            return value;
    }
}

function Detail({
    label,
    wide = false,
    children,
}: {
    label: string;
    wide?: boolean;
    children: React.ReactNode;
}) {
    return (
        <div className={wide ? 'sm:col-span-2' : undefined}>
            <dt className="text-xs font-medium tracking-wide text-surface-500 dark:text-surface-300">
                {label}
            </dt>
            <dd className="mt-1 text-sm break-words whitespace-pre-wrap">{children}</dd>
        </div>
    );
}

export default function CatalogShow({
    catalog,
    record,
    canUpdate,
    canDelete,
    canRestore,
    actions,
}: CatalogShowProps & {
    catalog: CatalogDefinition;
    record: CatalogRecord;
    /** Links one catalogue adds to the toolbar. */
    actions?: React.ReactNode;
}) {
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deletePending, setDeletePending] = useState(false);
    const [restorePending, setRestorePending] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const [actionError, setActionError] = useState<string | null>(null);
    const base = `/${catalog.resource}`;
    const name = catalogName(catalog, record);
    const deleted = record.deleted_at !== null;
    const headingId = useId();
    const detailsRef = useRef<HTMLElement>(null);
    // Delete and Restore replace each other, so focus needs somewhere that stays.
    const [wasDeleted, setWasDeleted] = useState(false);

    const confirmDelete = (): void => {
        if (deletePending) {
            return;
        }

        setDeletePending(true);
        setDeleteError(null);
        router.delete(`${base}/${record.uuid}`, {
            preserveScroll: true,
            ...interruptibleWriteHandlers(
                setDeleteError,
                `The ${catalog.singular} could not be deleted. Try again.`,
            ),
            onSuccess: () => {
                setWasDeleted(true);
                setDeleteOpen(false);
            },
            onFinish: () => setDeletePending(false),
        });
    };

    const restore = (): void => {
        if (restorePending) {
            return;
        }

        setRestorePending(true);
        setActionError(null);
        router.patch(
            `${base}/${record.uuid}/restore`,
            {},
            {
                preserveScroll: true,
                ...interruptibleWriteHandlers(setActionError),
                onSuccess: () => detailsRef.current?.focus(),
                onFinish: () => setRestorePending(false),
            },
        );
    };

    return (
        <div className="flex flex-col gap-6">
            <div className="flex flex-wrap items-center gap-2">
                <Button render={<Link href={base} />} nativeButton={false} variant="outline">
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    {catalog.title}
                </Button>
                {actions}
                {canUpdate && !deleted ? (
                    <Button
                        render={<Link href={`${base}/${record.uuid}/edit`} />}
                        nativeButton={false}
                    >
                        <Pencil className="size-4" aria-hidden="true" />
                        Edit
                    </Button>
                ) : null}
                {canRestore && deleted ? (
                    <Button
                        type="button"
                        onClick={restore}
                        disabled={restorePending}
                        aria-busy={restorePending || undefined}
                    >
                        {restorePending ? (
                            <Loader2
                                className="size-4 animate-spin motion-reduce:animate-none"
                                aria-hidden="true"
                            />
                        ) : (
                            <RotateCcw className="size-4" aria-hidden="true" />
                        )}
                        {restorePending ? 'Restoring…' : 'Restore'}
                    </Button>
                ) : null}
                {canDelete && !deleted ? (
                    <Button
                        type="button"
                        variant="destructive"
                        onClick={() => {
                            setDeleteError(null);
                            setWasDeleted(false);
                            setDeleteOpen(true);
                        }}
                    >
                        <Trash2 className="size-4" aria-hidden="true" />
                        Delete
                    </Button>
                ) : null}
            </div>

            {actionError !== null ? (
                <p
                    role="alert"
                    className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                >
                    {actionError}
                </p>
            ) : null}

            <section
                ref={detailsRef}
                tabIndex={-1}
                aria-labelledby={headingId}
                className="rounded-xl transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
            >
                <Card>
                    <CardHeader>
                        <CardTitle id={headingId} className="flex flex-wrap items-center gap-2">
                            <span className="min-w-0 wrap-anywhere">{name}</span>
                            {deleted ? <Tag variant="destructive">Deleted</Tag> : null}
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-5 sm:grid-cols-2">
                            {catalog.nameKind === 'email' ? (
                                <Detail label={catalog.nameLabel} wide>
                                    <a href={`mailto:${name}`} className={LINK_CLASS}>
                                        {name}
                                    </a>
                                </Detail>
                            ) : null}
                            {catalog.fields.map((field) => (
                                <Detail
                                    key={field.key}
                                    label={field.label}
                                    wide={field.kind === 'textarea'}
                                >
                                    {fieldValue(field, record[field.key])}
                                </Detail>
                            ))}
                            {catalog.hasAuthor ? (
                                <Detail label="Added by">{record.created_by ?? <NotSet />}</Detail>
                            ) : null}
                            <Detail label="Created">
                                {formatDateTime(record.created_at) || <NotSet />}
                            </Detail>
                            <Detail label="Updated">
                                {formatDateTime(record.updated_at) || <NotSet />}
                            </Detail>
                            {deleted ? (
                                <Detail label="Deleted">
                                    {formatDateTime(record.deleted_at) || <NotSet />}
                                </Detail>
                            ) : null}
                        </dl>
                    </CardContent>
                </Card>
            </section>

            <CrudDialog
                open={deleteOpen}
                onOpenChange={(open) => {
                    if (!open && !deletePending) {
                        setDeleteOpen(false);
                    }
                }}
                title={`Delete ${catalog.singular}?`}
                description={
                    catalog.deleteNote ?? 'The record is soft-deleted and can be restored later.'
                }
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={deletePending}
                error={deleteError}
                finalFocus={wasDeleted ? detailsRef : undefined}
                onConfirm={confirmDelete}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">{name}</p>
            </CrudDialog>
        </div>
    );
}

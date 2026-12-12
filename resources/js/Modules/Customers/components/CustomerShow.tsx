import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Home,
    Loader2,
    Mail,
    MapPin,
    Pencil,
    Phone,
    Plus,
    RotateCcw,
    Smartphone,
    Trash2,
} from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import NotSet from '@/Components/NotSet';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import { formatDateTime } from '@/lib/date';
import { formatPhoneDisplay } from '@/lib/phone';
import {
    cityLine,
    customerUrl,
    CUSTOMERS,
    initialsOf,
    isDeleted,
    newPropertyForCustomerUrl,
    propertyUrl,
    roleVariant,
    type Customer,
    type CustomerProperty,
} from '../definitions';
import { useRecordWrites } from '../hooks/useRecordWrites';

export interface CustomerShowProps {
    customer: Customer;
    properties: CustomerProperty[];
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
    canCreateProperty: boolean;
}

const MUTED = 'text-surface-600 dark:text-surface-300';

const CONTACT_LINK =
    'rounded-sm underline-offset-2 transition-colors duration-150 hover:text-aq-accent hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none';

function Detail({
    label,
    icon,
    children,
}: {
    label: string;
    icon?: React.ReactNode;
    children: React.ReactNode;
}) {
    return (
        <div>
            <dt className="flex items-center gap-1.5 text-xs font-medium tracking-wide text-surface-500 dark:text-surface-300">
                {icon === undefined ? null : <span aria-hidden="true">{icon}</span>}
                {label}
            </dt>
            <dd className="mt-1 text-sm break-words">{children}</dd>
        </div>
    );
}

function PhoneLink({ value }: { value: string | null }) {
    if (value === null || value === '') {
        return <NotSet />;
    }

    return (
        <a href={`tel:${value}`} className={`tabular-nums ${CONTACT_LINK}`}>
            {formatPhoneDisplay(value, 'US')}
        </a>
    );
}

function PropertyRow({ property, linked }: { property: CustomerProperty; linked: boolean }) {
    const line2 =
        property.address2 === null || property.address2 === '' ? '' : `, ${property.address2}`;
    const body = (
        <>
            <span className="flex min-w-0 items-start gap-3">
                <span
                    aria-hidden="true"
                    className="grid size-9 shrink-0 place-items-center rounded-lg bg-aq-accent/10 text-aq-accent"
                >
                    <MapPin className="size-4" />
                </span>
                <span className="flex min-w-0 flex-col">
                    <span className="font-medium break-words text-surface-900 dark:text-surface-0">
                        {property.address}
                        {line2}
                    </span>
                    <span className={`text-xs ${MUTED}`}>{cityLine(property) || <NotSet />}</span>
                </span>
            </span>
            <Tag variant={roleVariant(property.role)} className="shrink-0">
                {property.role_label}
            </Tag>
        </>
    );
    const row =
        'flex items-start justify-between gap-3 rounded-xl border border-aq-shell-line p-3 transition-colors duration-150 motion-reduce:transition-none';

    return linked ? (
        <Link
            href={propertyUrl(property.property_uuid)}
            className={`${row} hover:bg-surface-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus dark:hover:bg-surface-800`}
        >
            {body}
        </Link>
    ) : (
        <div className={row}>{body}</div>
    );
}

export default function CustomerShow({
    customer,
    properties,
    canUpdate,
    canDelete,
    canRestore,
    canCreateProperty,
}: CustomerShowProps) {
    const { authPermissions } = usePage().props;
    const canOpenProperty = authPermissions.includes('VIEW_PROPERTY');
    const writes = useRecordWrites(customerUrl, CUSTOMERS.singular);
    const [deleteOpen, setDeleteOpen] = useState(false);
    // Delete and Restore replace each other, so focus needs somewhere that stays.
    const [wasDeleted, setWasDeleted] = useState(false);
    const headingId = useId();
    const detailsRef = useRef<HTMLElement>(null);
    const deleted = isDeleted(customer);

    return (
        <div className="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    render={<Link href={customerUrl()} />}
                    nativeButton={false}
                    variant="outline"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    {CUSTOMERS.title}
                </Button>
                {canUpdate && !deleted ? (
                    <Button
                        render={<Link href={customerUrl(customer.uuid, '/edit')} />}
                        nativeButton={false}
                    >
                        <Pencil className="size-4" aria-hidden="true" />
                        Edit
                    </Button>
                ) : null}
                {canCreateProperty && !deleted ? (
                    <Button
                        render={<Link href={newPropertyForCustomerUrl(customer.uuid)} />}
                        nativeButton={false}
                        variant="outline"
                    >
                        <Plus className="size-4" aria-hidden="true" />
                        Add property
                    </Button>
                ) : null}
                {canRestore && deleted ? (
                    <Button
                        type="button"
                        onClick={() =>
                            writes.restore(customer.uuid, () => detailsRef.current?.focus())
                        }
                        disabled={writes.writePending}
                        aria-busy={writes.writePending || undefined}
                    >
                        {writes.writePending ? (
                            <Loader2
                                className="size-4 animate-spin motion-reduce:animate-none"
                                aria-hidden="true"
                            />
                        ) : (
                            <RotateCcw className="size-4" aria-hidden="true" />
                        )}
                        {writes.writePending ? 'Restoring…' : 'Restore'}
                    </Button>
                ) : null}
                {canDelete && !deleted ? (
                    <Button
                        type="button"
                        variant="destructive"
                        onClick={() => {
                            writes.clearErrors();
                            setWasDeleted(false);
                            setDeleteOpen(true);
                        }}
                    >
                        <Trash2 className="size-4" aria-hidden="true" />
                        Delete
                    </Button>
                ) : null}
            </div>

            {writes.writeError === null ? null : (
                <p
                    role="alert"
                    className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                >
                    {writes.writeError}
                </p>
            )}

            <section
                ref={detailsRef}
                tabIndex={-1}
                aria-labelledby={headingId}
                className="rounded-xl transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
            >
                <Card>
                    <CardHeader>
                        <div className="flex items-center gap-4">
                            <span
                                aria-hidden="true"
                                className="grid size-14 shrink-0 place-items-center rounded-2xl bg-aq-accent/10 text-lg font-semibold text-aq-accent"
                            >
                                {initialsOf(customer.full_name)}
                            </span>
                            <div className="flex min-w-0 flex-col gap-1">
                                <CardTitle
                                    id={headingId}
                                    className="flex flex-wrap items-center gap-2 text-xl"
                                >
                                    <span className="min-w-0 wrap-anywhere">
                                        {customer.full_name}
                                    </span>
                                    {deleted ? <Tag variant="destructive">Deleted</Tag> : null}
                                </CardTitle>
                                <CardDescription>
                                    {customer.occupation === null || customer.occupation === ''
                                        ? 'No occupation on file'
                                        : customer.occupation}
                                </CardDescription>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-5 sm:grid-cols-2">
                            <Detail label="Email" icon={<Mail className="size-3.5" />}>
                                <a href={`mailto:${customer.email}`} className={CONTACT_LINK}>
                                    {customer.email}
                                </a>
                            </Detail>
                            <Detail label="Cell phone" icon={<Smartphone className="size-3.5" />}>
                                <PhoneLink value={customer.cell_phone} />
                            </Detail>
                            <Detail label="Home phone" icon={<Phone className="size-3.5" />}>
                                <PhoneLink value={customer.home_phone} />
                            </Detail>
                            <Detail label="Added">
                                {formatDateTime(customer.created_at) || <NotSet />}
                            </Detail>
                            <Detail label="Updated">
                                {formatDateTime(customer.updated_at) || <NotSet />}
                            </Detail>
                            {deleted ? (
                                <Detail label="Deleted">
                                    {formatDateTime(customer.deleted_at) || <NotSet />}
                                </Detail>
                            ) : null}
                        </dl>
                    </CardContent>
                </Card>
            </section>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <Home className="size-4 text-aq-accent" aria-hidden="true" />
                        Properties
                        <span className={`text-sm font-normal ${MUTED}`}>
                            ({properties.length})
                        </span>
                    </CardTitle>
                    <CardDescription>
                        Every property this customer owns or signs for, with the role they hold.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {properties.length === 0 ? (
                        <div className="flex flex-col items-start gap-3 rounded-xl border border-dashed border-aq-shell-line p-5">
                            <p className={`text-sm ${MUTED}`}>
                                No properties on file for this customer yet.
                            </p>
                            {canCreateProperty && !deleted ? (
                                <Button
                                    render={
                                        <Link href={newPropertyForCustomerUrl(customer.uuid)} />
                                    }
                                    nativeButton={false}
                                    variant="outline"
                                >
                                    <Plus className="size-4" aria-hidden="true" />
                                    Add the first property
                                </Button>
                            ) : null}
                        </div>
                    ) : (
                        <ul className="flex flex-col gap-2">
                            {properties.map((property) => (
                                <li key={property.property_uuid}>
                                    <PropertyRow property={property} linked={canOpenProperty} />
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>

            <CrudDialog
                open={deleteOpen}
                onOpenChange={(open) => {
                    if (!open && !writes.deletePending) {
                        setDeleteOpen(false);
                    }
                }}
                title={`Delete ${CUSTOMERS.singular}?`}
                description="The customer is soft-deleted and can be restored later. A customer who is the last owner of a property cannot be deleted."
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={writes.deletePending}
                error={writes.deleteError}
                finalFocus={wasDeleted ? detailsRef : undefined}
                onConfirm={() =>
                    writes.remove(customer.uuid, () => {
                        setWasDeleted(true);
                        setDeleteOpen(false);
                    })
                }
            >
                <p className={`text-sm ${MUTED}`}>{customer.full_name}</p>
            </CrudDialog>
        </div>
    );
}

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
import { Button, buttonVariants } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import { formatDateTime } from '@/lib/date';
import { formatPhoneDisplay } from '@/lib/phone';
import { cn } from '@/lib/utils';
import {
    cityLine,
    customerUrl,
    CUSTOMERS,
    initialsOf,
    isDeleted,
    mailtoHref,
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

/* Real links (they leave the app), drawn as buttons. `cn` drops the base classes a variant replaces. */
const QUICK_ACTION = cn(buttonVariants({ variant: 'outline', size: 'lg' }));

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

function PropertyRow({ property }: { property: CustomerProperty }) {
    const line2 =
        property.address2 === null || property.address2 === '' ? '' : `, ${property.address2}`;
    return (
        <Link
            href={propertyUrl(property.property_uuid)}
            className="flex items-start justify-between gap-3 rounded-xl border border-aq-shell-line p-3 transition-colors duration-150 hover:bg-surface-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:hover:bg-surface-800"
        >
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
        </Link>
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
    // The server sends no address without this right: say so, not "there are none".
    const viewsProperties = authPermissions.includes('VIEW_PROPERTY');
    const canList = authPermissions.includes('VIEW_ANY_CUSTOMER');
    const writes = useRecordWrites(customerUrl, CUSTOMERS.singular);
    const [deleteOpen, setDeleteOpen] = useState(false);
    // Delete and Restore replace each other, so focus needs somewhere that stays.
    const [wasDeleted, setWasDeleted] = useState(false);
    const headingId = useId();
    const detailsRef = useRef<HTMLElement>(null);
    const deleted = isDeleted(customer);
    // The number to ring: the cell phone, else the home phone.
    const phone = customer.cell_phone || customer.home_phone || null;

    return (
        <div className="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div className="flex flex-wrap items-center gap-2">
                {canList ? (
                    <Button
                        render={<Link href={customerUrl()} />}
                        nativeButton={false}
                        variant="outline"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        {CUSTOMERS.title}
                    </Button>
                ) : null}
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
                        focusableWhenDisabled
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
                        // Apart from the everyday actions, so it is not hit by mistake.
                        className="ml-auto"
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
                        <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex min-w-0 items-center gap-4">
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
                            {deleted ? null : (
                                <div className="flex shrink-0 flex-wrap gap-2">
                                    {phone === null ? null : (
                                        <a
                                            aria-label={`Call ${customer.full_name}`}
                                            href={`tel:${phone}`}
                                            className={QUICK_ACTION}
                                        >
                                            <Phone className="size-4" aria-hidden="true" />
                                            Call
                                        </a>
                                    )}
                                    <a
                                        aria-label={`Email ${customer.full_name}`}
                                        href={mailtoHref(customer.email)}
                                        className={QUICK_ACTION}
                                    >
                                        <Mail className="size-4" aria-hidden="true" />
                                        Email
                                    </a>
                                </div>
                            )}
                        </div>
                    </CardHeader>
                </Card>
            </section>

            {/* Related records first; the details sit beside them on a wide screen. */}
            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Home className="size-4 text-aq-accent" aria-hidden="true" />
                            Properties
                            {viewsProperties ? (
                                <span className={`text-sm font-normal ${MUTED}`}>
                                    ({properties.length})
                                </span>
                            ) : null}
                        </CardTitle>
                        <CardDescription>
                            Every property this customer owns or signs for, with the role they hold.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {!viewsProperties ? (
                            <p
                                className={`rounded-xl border border-dashed border-aq-shell-line p-5 text-sm ${MUTED}`}
                            >
                                Your role cannot view property records.
                            </p>
                        ) : properties.length === 0 ? (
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
                                        <PropertyRow property={property} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Contact details</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-5 sm:grid-cols-2 xl:grid-cols-1">
                            <Detail label="Email" icon={<Mail className="size-3.5" />}>
                                <a href={mailtoHref(customer.email)} className={CONTACT_LINK}>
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
            </div>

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

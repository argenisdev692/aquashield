import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ExternalLink,
    Globe2,
    Loader2,
    MapPin,
    MapPinned,
    Pencil,
    RotateCcw,
    Trash2,
} from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import NotSet from '@/Components/NotSet';
import { Button, buttonVariants } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import { formatDateTime } from '@/lib/date';
import { cn } from '@/lib/utils';
import {
    cityLine,
    isDeleted,
    mapsUrl,
    propertyUrl,
    PROPERTIES,
    singleLineAddress,
    type Option,
    type Property,
    type PropertyCustomer,
} from '../definitions';
import { useRecordWrites } from '../hooks/useRecordWrites';
import PropertyPeopleCard from './PropertyPeopleCard';

export interface PropertyShowProps {
    property: Property;
    customers: PropertyCustomer[];
    roles: Option[];
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
}

const MUTED = 'text-surface-600 dark:text-surface-300';

function Detail({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div>
            <dt className="text-xs font-medium tracking-wide text-surface-500 dark:text-surface-300">
                {label}
            </dt>
            <dd className="mt-1 text-sm break-words">{children}</dd>
        </div>
    );
}

export default function PropertyShow({
    property,
    customers,
    roles,
    canUpdate,
    canDelete,
    canRestore,
}: PropertyShowProps) {
    const { authPermissions } = usePage().props;
    const writes = useRecordWrites(propertyUrl, PROPERTIES.singular);
    const [deleteOpen, setDeleteOpen] = useState(false);
    // Deleting now would cancel the change of people that is in flight.
    const [peopleBusy, setPeopleBusy] = useState(false);
    // Delete and Restore replace each other, so focus needs somewhere that stays.
    const [wasDeleted, setWasDeleted] = useState(false);
    const headingId = useId();
    const detailsRef = useRef<HTMLElement>(null);
    const deleted = isDeleted(property);
    const pinned =
        property.latitude !== null &&
        property.latitude !== '' &&
        property.longitude !== null &&
        property.longitude !== '';
    const line = cityLine(property);

    return (
        <div className="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div className="flex flex-wrap items-center gap-2">
                {authPermissions.includes('VIEW_ANY_PROPERTY') ? (
                    <Button
                        render={<Link href={propertyUrl()} />}
                        nativeButton={false}
                        variant="outline"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        {PROPERTIES.title}
                    </Button>
                ) : null}
                {canUpdate && !deleted ? (
                    <Button
                        render={<Link href={propertyUrl(property.uuid, '/edit')} />}
                        nativeButton={false}
                    >
                        <Pencil className="size-4" aria-hidden="true" />
                        Edit address
                    </Button>
                ) : null}
                {canRestore && deleted ? (
                    <Button
                        type="button"
                        onClick={() =>
                            writes.restore(property.uuid, () => detailsRef.current?.focus())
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
                        disabled={peopleBusy}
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
                                    className="grid size-14 shrink-0 place-items-center rounded-2xl bg-aq-accent/10 text-aq-accent"
                                >
                                    <MapPin className="size-6" />
                                </span>
                                <div className="flex min-w-0 flex-col gap-1">
                                    <CardTitle
                                        id={headingId}
                                        className="flex flex-wrap items-center gap-2 text-xl"
                                    >
                                        <span className="min-w-0 wrap-anywhere">
                                            {property.address}
                                        </span>
                                        {deleted ? <Tag variant="destructive">Deleted</Tag> : null}
                                    </CardTitle>
                                    <CardDescription>
                                        {singleLineAddress({
                                            address: '',
                                            address2: property.address2,
                                            city: property.city,
                                            state: property.state,
                                            zip_code: property.zip_code,
                                        }) || 'No further address details on file'}
                                    </CardDescription>
                                </div>
                            </div>
                            {/*
                             * An outside site: a real link (it navigates, so it must not be
                             * announced as a button) that opens a new tab and hands it nothing.
                             */}
                            <a
                                href={mapsUrl(property)}
                                target="_blank"
                                rel="noopener noreferrer"
                                className={cn(
                                    buttonVariants({ variant: 'outline', size: 'lg' }),
                                    'shrink-0 self-start sm:self-center',
                                )}
                            >
                                <ExternalLink className="size-4" aria-hidden="true" />
                                Open in Google Maps
                                <span className="sr-only"> (opens in a new tab)</span>
                            </a>
                        </div>
                    </CardHeader>
                </Card>
            </section>

            {/* Related records first; the details sit beside them on a wide screen. */}
            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
                {/* Keyed: another property must never inherit this one's draft. */}
                <PropertyPeopleCard
                    key={property.uuid}
                    propertyUuid={property.uuid}
                    people={customers}
                    roles={roles}
                    canManage={canUpdate && !deleted}
                    canOpenCustomer={authPermissions.includes('VIEW_CUSTOMER')}
                    onPendingChange={setPeopleBusy}
                />

                <Card>
                    <CardHeader>
                        <CardTitle>Address details</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-5 sm:grid-cols-2 xl:grid-cols-1">
                            <Detail label="Street address">{property.address}</Detail>
                            <Detail label="Apartment, suite or unit">
                                {property.address2 === null || property.address2 === '' ? (
                                    <NotSet />
                                ) : (
                                    property.address2
                                )}
                            </Detail>
                            <Detail label="City, state and ZIP">{line || <NotSet />}</Detail>
                            <Detail label="Country">
                                <span className="inline-flex items-center gap-1.5">
                                    <Globe2
                                        className="size-3.5 text-aq-accent"
                                        aria-hidden="true"
                                    />
                                    {property.country}
                                </span>
                            </Detail>
                            <Detail label="Map pin">
                                {pinned ? (
                                    <span className="inline-flex items-center gap-1.5 text-aq-success-strong">
                                        <MapPinned className="size-3.5" aria-hidden="true" />
                                        <span className="tabular-nums">
                                            {property.latitude}, {property.longitude}
                                        </span>
                                    </span>
                                ) : (
                                    <span className={MUTED}>
                                        Not pinned. Edit the address and pick a match from the
                                        search.
                                    </span>
                                )}
                            </Detail>
                            <Detail label="Added">
                                {formatDateTime(property.created_at) || <NotSet />}
                            </Detail>
                            <Detail label="Updated">
                                {formatDateTime(property.updated_at) || <NotSet />}
                            </Detail>
                            {deleted ? (
                                <Detail label="Deleted">
                                    {formatDateTime(property.deleted_at) || <NotSet />}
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
                title={`Delete ${PROPERTIES.singular}?`}
                description="The property is soft-deleted and can be restored later, as long as its address is not taken in the meantime."
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={writes.deletePending}
                error={writes.deleteError}
                finalFocus={wasDeleted ? detailsRef : undefined}
                onConfirm={() =>
                    writes.remove(property.uuid, () => {
                        setWasDeleted(true);
                        setDeleteOpen(false);
                    })
                }
            >
                <p className={`text-sm ${MUTED}`}>{singleLineAddress(property)}</p>
            </CrudDialog>
        </div>
    );
}

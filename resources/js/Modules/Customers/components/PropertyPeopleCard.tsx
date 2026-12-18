/**
 * Who is on a property: one place per role, and — for someone allowed to change
 * it — the one place to do it.
 *
 * Every change is its own Inertia write against the ownership endpoint, so the
 * server's rules (one person per role, always an owner) answer each one. The
 * page never decides them: a refusal comes back as a 422 and is shown where the
 * change was asked for, and the list stays as it was. A change of owner says who
 * moves where before anyone agrees to it.
 */
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowUpRight, Repeat, UserMinus, Users } from 'lucide-react';
import { lazy, Suspense, useId, useRef, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import DataTableRowActions, {
    type DataTableRowAction,
} from '@/Components/DataTable/DataTableRowActions';
import { FormAlert } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { interruptibleWriteHandlers } from '@/lib/inertia-errors';
import {
    customerUrl,
    initialsOf,
    placeForPreviousOwner,
    propertyPersonUrl,
    type Option,
    type PropertyCustomer,
    type PropertyRole,
} from '../definitions';
import { isPropertyRole } from '../schemas/property';
import { MUTED, RECORD_LINK } from './styles';

/*
 * Loaded on the first use: most visits only read the page, and the dialog brings
 * the phone library and the quick-create form with it.
 */
const CustomerPickerDialog = lazy(() => import('./CustomerPickerDialog'));

interface PropertyPeopleCardProps {
    propertyUuid: string;
    people: PropertyCustomer[];
    roles: Option[];
    /** May change who is on the property (UPDATE_PROPERTY on a live property). */
    canManage: boolean;
    /** May open a customer's file (VIEW_CUSTOMER). */
    canOpenCustomer: boolean;
    /** Told while a change is in flight, so the page can hold its own writes. */
    onPendingChange?: (pending: boolean) => void;
}

export default function PropertyPeopleCard({
    propertyUuid,
    people,
    roles,
    canManage,
    canOpenCustomer,
    onPendingChange,
}: PropertyPeopleCardProps) {
    const { authPermissions } = usePage().props;
    const [pending, setPending] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [picking, setPicking] = useState<Option | null>(null);
    const [confirming, setConfirming] = useState<{
        kind: 'remove' | 'promote';
        person: PropertyCustomer;
    } | null>(null);
    const [dialogError, setDialogError] = useState<string | null>(null);
    const [confirmed, setConfirmed] = useState(false);
    const headingRef = useRef<HTMLHeadingElement>(null);
    const groupId = useId();

    const holders = (role: string): PropertyCustomer[] =>
        people.filter((person) => person.role === role);
    const labelOf = (role: string): string =>
        roles.find((option) => option.value === role)?.label.toLowerCase() ?? role;
    const canReplaceOwner = placeForPreviousOwner(people, null) !== null;

    const markPending = (next: boolean): void => {
        setPending(next);
        onPendingChange?.(next);
    };

    const write = (
        method: 'put' | 'delete',
        customerUuid: string,
        body: { role: PropertyRole } | undefined,
        onSuccess?: () => void,
        report: (message: string) => void = setError,
    ): void => {
        if (pending) {
            return;
        }

        markPending(true);
        setError(null);
        setDialogError(null);

        const options = {
            preserveScroll: true,
            ...interruptibleWriteHandlers(report),
            onSuccess,
            onFinish: () => markPending(false),
        };
        const url = propertyPersonUrl(propertyUuid, customerUuid);

        if (method === 'put' && body !== undefined) {
            router.put(url, body, options);
        } else {
            router.delete(url, options);
        }
    };

    const ask = (kind: 'remove' | 'promote', person: PropertyCustomer): void => {
        setDialogError(null);
        setConfirmed(false);
        setConfirming({ kind, person });
    };

    const confirm = (): void => {
        if (confirming === null) {
            return;
        }

        const promote = confirming.kind === 'promote';

        write(
            promote ? 'put' : 'delete',
            confirming.person.customer_uuid,
            promote ? { role: 'owner' } : undefined,
            () => {
                setConfirmed(true);
                setConfirming(null);
            },
            setDialogError,
        );
    };

    const assign = (option: Option): void => {
        const role = picking?.value ?? null;

        if (isPropertyRole(role)) {
            write(
                'put',
                option.value,
                { role },
                () => {
                    setPicking(null);
                    headingRef.current?.focus();
                },
                setDialogError,
            );
        }
    };

    /** What happens to the current owner, in words, before anyone agrees to it. */
    const handOver = (newOwnerUuid: string | null): string | undefined => {
        const current = holders('owner')[0];
        const place = placeForPreviousOwner(people, newOwnerUuid);

        return current === undefined || place === null
            ? undefined
            : `${current.full_name} moves to ${labelOf(place)}.`;
    };

    const actionsFor = (person: PropertyCustomer): DataTableRowAction[] => {
        const owner = person.role === 'owner';

        // The only owner is replaced, never moved or removed.
        if (owner && holders('owner').length === 1) {
            return [];
        }

        const moves = roles.flatMap((option): DataTableRowAction[] => {
            const role = option.value;

            return isPropertyRole(role) && role !== 'owner' && holders(role).length === 0
                ? [
                      {
                          label: `Move to ${labelOf(role)}`,
                          icon: <Repeat className="size-4" />,
                          // The row is rebuilt under its new place, menu and all.
                          onClick: () =>
                              write('put', person.customer_uuid, { role }, () =>
                                  headingRef.current?.focus(),
                              ),
                      },
                  ]
                : [];
        });

        const actions: DataTableRowAction[] = [
            ...(owner
                ? []
                : [
                      {
                          label: 'Make owner',
                          icon: <ArrowUpRight className="size-4" />,
                          onClick: () => ask('promote', person),
                      },
                  ]),
            ...moves,
            {
                label: 'Remove',
                icon: <UserMinus className="size-4" />,
                destructive: true,
                onClick: () => ask('remove', person),
            },
        ];

        // One change at a time: a second would cancel the one in flight.
        return actions.map((action) =>
            action.href === undefined ? { ...action, disabled: pending } : action,
        );
    };

    const pickerButton = (option: Option, text: string, disabled: boolean) => (
        <Button
            type="button"
            variant="outline"
            size="sm"
            disabled={disabled}
            // The button just pressed stays focusable while the write is in flight.
            focusableWhenDisabled
            onClick={() => {
                setDialogError(null);
                setPicking(option);
            }}
        >
            {text}
        </Button>
    );

    return (
        <Card>
            <CardHeader>
                {/* The title is the heading and the focus target: a nested heading would be announced twice. */}
                <CardTitle
                    ref={headingRef}
                    tabIndex={-1}
                    className="flex items-center gap-2 rounded-sm transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
                >
                    <Users className="size-4 text-aq-accent" aria-hidden="true" />
                    People
                    <span className={`text-sm font-normal ${MUTED}`}>({people.length})</span>
                </CardTitle>
                <CardDescription>
                    One owner, one co-owner and one additional signer. A property always keeps an
                    owner.
                </CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                <FormAlert message={error} />

                <ul className="flex flex-col gap-3" aria-busy={pending || undefined}>
                    {roles.map((role) => {
                        const held = holders(role.value);
                        const titleId = `${groupId}-${role.value}`;

                        return (
                            <li key={role.value}>
                                <div
                                    role="group"
                                    aria-labelledby={titleId}
                                    className="flex flex-col gap-2 rounded-xl border border-aq-shell-line p-3"
                                >
                                    <span id={titleId} className={`text-xs font-semibold ${MUTED}`}>
                                        {role.label}
                                    </span>

                                    {held.map((person) => (
                                        <div
                                            key={person.customer_uuid}
                                            className="flex flex-wrap items-center justify-between gap-3"
                                        >
                                            <span className="flex min-w-0 items-center gap-3">
                                                <span
                                                    aria-hidden="true"
                                                    className="grid size-9 shrink-0 place-items-center rounded-full bg-aq-accent/10 text-xs font-semibold text-aq-accent-text"
                                                >
                                                    {initialsOf(person.full_name)}
                                                </span>
                                                {canOpenCustomer ? (
                                                    <Link
                                                        href={customerUrl(person.customer_uuid)}
                                                        className={`${RECORD_LINK} min-w-0 wrap-anywhere`}
                                                    >
                                                        {person.full_name}
                                                    </Link>
                                                ) : (
                                                    <span className="min-w-0 font-medium wrap-anywhere text-surface-900 dark:text-surface-0">
                                                        {person.full_name}
                                                    </span>
                                                )}
                                            </span>
                                            {canManage ? (
                                                <span className="flex items-center gap-2">
                                                    {role.value === 'owner'
                                                        ? pickerButton(
                                                              role,
                                                              'Change owner',
                                                              pending || !canReplaceOwner,
                                                          )
                                                        : null}
                                                    <DataTableRowActions
                                                        label={`Actions for ${person.full_name}`}
                                                        actions={actionsFor(person)}
                                                    />
                                                </span>
                                            ) : null}
                                        </div>
                                    ))}

                                    {held.length === 0 ? (
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className={`text-sm ${MUTED}`}>Empty</span>
                                            {canManage
                                                ? pickerButton(
                                                      role,
                                                      `Add ${role.label.toLowerCase()}`,
                                                      pending,
                                                  )
                                                : null}
                                        </div>
                                    ) : null}

                                    {role.value === 'owner' && canManage && !canReplaceOwner ? (
                                        <p className={`text-xs ${MUTED}`}>
                                            To bring in a new owner, remove someone first.
                                        </p>
                                    ) : null}
                                </div>
                            </li>
                        );
                    })}
                </ul>
                {/* Always mounted: a live region added with its text is often not read. */}
                <p role="status" className={pending ? `text-xs ${MUTED}` : 'sr-only'}>
                    {pending ? 'Saving the change…' : ''}
                </p>
            </CardContent>

            {picking === null ? null : (
                <Suspense
                    fallback={
                        <p role="status" className={`px-4 text-xs ${MUTED}`}>
                            Opening the customer search…
                        </p>
                    }
                >
                    <CustomerPickerDialog
                        title={
                            picking.value === 'owner' && holders('owner').length > 0
                                ? 'Change owner'
                                : `Add ${picking.label.toLowerCase()}`
                        }
                        description={picking.value === 'owner' ? handOver(null) : undefined}
                        submitLabel={picking.value === 'owner' ? 'Save' : 'Add'}
                        excluded={people.map((person) => person.customer_uuid)}
                        processing={pending}
                        failure={dialogError}
                        canCreate={authPermissions.includes('CREATE_CUSTOMER')}
                        onPick={assign}
                        onClose={() => setPicking(null)}
                    />
                </Suspense>
            )}

            <CrudDialog
                open={confirming !== null}
                onOpenChange={(open) => {
                    if (!open && !pending) {
                        setConfirming(null);
                    }
                }}
                title={
                    confirming?.kind === 'promote' ? 'Make owner?' : 'Remove from this property?'
                }
                description={
                    confirming?.kind === 'promote'
                        ? handOver(confirming.person.customer_uuid)
                        : 'They stay on file as a customer. The property always needs an owner.'
                }
                confirmLabel={confirming?.kind === 'promote' ? 'Make owner' : 'Remove'}
                confirmVariant={confirming?.kind === 'promote' ? 'default' : 'destructive'}
                loading={pending}
                error={dialogError}
                finalFocus={confirmed ? headingRef : undefined}
                onConfirm={confirm}
            >
                <p className={`text-sm ${MUTED}`}>
                    {confirming === null
                        ? null
                        : `${confirming.person.full_name} · ${confirming.person.role_label}`}
                </p>
            </CrudDialog>
        </Card>
    );
}

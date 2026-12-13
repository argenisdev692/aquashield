/**
 * Who is on a property, and — for someone allowed to change it — the one place
 * to change it: put a person on, change the role they hold, take them off.
 *
 * Every change is its own Inertia write against the ownership endpoint, so the
 * server's rule ("a property keeps an active owner") answers each one. The page
 * never decides it: a refusal comes back as a 422 and is shown here, in place,
 * and the list stays as it was.
 */
import { Link, router } from '@inertiajs/react';
import { Loader2, UserMinus, UserPlus, Users } from 'lucide-react';
import { useRef, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { FilterSelectField, SelectField, type SelectOption } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import { Tag } from '@/Components/ui/tag';
import { interruptibleWriteHandlers } from '@/lib/inertia-errors';
import {
    customerUrl,
    initialsOf,
    propertyPersonUrl,
    roleVariant,
    type Option,
    type PropertyCustomer,
    type PropertyRole,
} from '../definitions';
import { searchCustomers } from '../hooks/searchCustomers';
import { isPropertyRole } from '../schemas/property';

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

type RoleValue = PropertyRole;

const MUTED = 'text-surface-600 dark:text-surface-300';

const NAME_LINK =
    'rounded-sm font-medium text-surface-900 underline-offset-2 transition-colors duration-150 hover:text-aq-accent hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:text-surface-0';

export default function PropertyPeopleCard({
    propertyUuid,
    people,
    roles,
    canManage,
    canOpenCustomer,
    onPendingChange,
}: PropertyPeopleCardProps) {
    const [pending, setPending] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [removing, setRemoving] = useState<PropertyCustomer | null>(null);
    const [removeError, setRemoveError] = useState<string | null>(null);
    const [removeDone, setRemoveDone] = useState(false);
    const [candidate, setCandidate] = useState<string | null>(null);
    const [candidateRole, setCandidateRole] = useState<RoleValue>('co-owner');
    // Remounting the picker is how it forgets the person that was just added.
    const [pickerKey, setPickerKey] = useState(0);
    const headingRef = useRef<HTMLHeadingElement>(null);

    const roleOptions = roles.map((role) => ({ value: role.value, label: role.label }));
    const onProperty = new Set(people.map((person) => person.customer_uuid));
    const markPending = (next: boolean): void => {
        setPending(next);
        onPendingChange?.(next);
    };

    const write = (
        method: 'put' | 'delete',
        customerUuid: string,
        body: { role: RoleValue } | undefined,
        onSuccess?: () => void,
        report: (message: string) => void = setError,
    ): void => {
        if (pending) {
            return;
        }

        markPending(true);
        setError(null);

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

    const changeRole = (person: PropertyCustomer, value: string | null): void => {
        if (isPropertyRole(value) && value !== person.role) {
            write('put', person.customer_uuid, { role: value });
        }
    };

    const add = (): void => {
        if (candidate === null) {
            return;
        }

        write('put', candidate, { role: candidateRole }, () => {
            setCandidate(null);
            setPickerKey((key) => key + 1);
        });
    };

    const confirmRemove = (): void => {
        if (removing === null) {
            return;
        }

        setRemoveError(null);
        write(
            'delete',
            removing.customer_uuid,
            undefined,
            () => {
                setRemoveDone(true);
                setRemoving(null);
            },
            setRemoveError,
        );
    };

    // Someone already on the property is not offered again.
    const search = async (query: string, signal: AbortSignal): Promise<SelectOption[]> => {
        const found = await searchCustomers(query, signal);

        return found.filter((option) => !onProperty.has(String(option.value)));
    };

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
                    Owners, co-owners and additional signers. A property always keeps at least one
                    owner.
                </CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                {error === null ? null : (
                    <p
                        role="alert"
                        className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                    >
                        {error}
                    </p>
                )}

                {people.length === 0 ? (
                    <p
                        className={`rounded-xl border border-dashed border-aq-shell-line p-4 text-sm ${MUTED}`}
                    >
                        Nobody is on this property.
                    </p>
                ) : (
                    <ul className="flex flex-col gap-2" aria-busy={pending || undefined}>
                        {people.map((person) => (
                            <li
                                key={person.customer_uuid}
                                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-aq-shell-line p-3"
                            >
                                <span className="flex min-w-0 items-center gap-3">
                                    <span
                                        aria-hidden="true"
                                        className="grid size-9 shrink-0 place-items-center rounded-full bg-aq-accent/10 text-xs font-semibold text-aq-accent"
                                    >
                                        {initialsOf(person.full_name)}
                                    </span>
                                    {canOpenCustomer ? (
                                        <Link
                                            href={customerUrl(person.customer_uuid)}
                                            className={`${NAME_LINK} min-w-0 wrap-anywhere`}
                                        >
                                            {person.full_name}
                                        </Link>
                                    ) : (
                                        <span className="min-w-0 font-medium wrap-anywhere text-surface-900 dark:text-surface-0">
                                            {person.full_name}
                                        </span>
                                    )}
                                </span>

                                <span className="flex items-center gap-2">
                                    {canManage ? (
                                        <>
                                            <Select
                                                items={roleOptions}
                                                value={person.role}
                                                onValueChange={(value) => changeRole(person, value)}
                                                // Not `disabled`: that would drop the focus the user is on.
                                                readOnly={pending}
                                            >
                                                <SelectTrigger
                                                    aria-label={`Role of ${person.full_name}`}
                                                    className="h-9 w-44"
                                                >
                                                    <SelectValue>{person.role_label}</SelectValue>
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {roleOptions.map((option) => (
                                                        <SelectItem
                                                            key={option.value}
                                                            value={option.value}
                                                        >
                                                            {option.label}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-lg"
                                                disabled={pending}
                                                aria-label={`Remove ${person.full_name} from this property`}
                                                onClick={() => {
                                                    setRemoveError(null);
                                                    setRemoveDone(false);
                                                    setRemoving(person);
                                                }}
                                            >
                                                <UserMinus className="size-4" aria-hidden="true" />
                                            </Button>
                                        </>
                                    ) : (
                                        <Tag variant={roleVariant(person.role)}>
                                            {person.role_label}
                                        </Tag>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}

                {canManage ? (
                    <div className="flex flex-col gap-3 rounded-xl bg-surface-100 p-3 sm:p-4 dark:bg-surface-800">
                        <p className="flex items-center gap-2 text-sm font-semibold text-surface-800 dark:text-surface-100">
                            <UserPlus className="size-4 text-aq-accent" aria-hidden="true" />
                            Add a person
                        </p>
                        <div className="grid items-start gap-3 sm:grid-cols-[minmax(0,1fr)_12rem_auto]">
                            <FilterSelectField
                                key={pickerKey}
                                label="Customer"
                                name="new_customer_uuid"
                                value={candidate}
                                onChange={(value) =>
                                    setCandidate(value === null ? null : String(value))
                                }
                                fetcher={search}
                                placeholder="Search customers…"
                                searchPlaceholder="Type a name…"
                                emptyText="No customers found."
                                disabled={pending}
                                clearable={false}
                            />
                            <SelectField
                                label="Role"
                                name="new_role"
                                value={candidateRole}
                                onChange={(value) => {
                                    if (isPropertyRole(value)) {
                                        setCandidateRole(value);
                                    }
                                }}
                                options={roleOptions}
                                disabled={pending}
                            />
                            <Button
                                type="button"
                                className="sm:mt-6"
                                size="lg"
                                disabled={pending || candidate === null}
                                // The button just pressed stays focusable while it waits, and after the add.
                                focusableWhenDisabled
                                onClick={add}
                            >
                                {pending ? (
                                    <Loader2
                                        className="size-4 animate-spin motion-reduce:animate-none"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <UserPlus className="size-4" aria-hidden="true" />
                                )}
                                Add
                            </Button>
                        </div>
                    </div>
                ) : null}
            </CardContent>

            <CrudDialog
                open={removing !== null}
                onOpenChange={(open) => {
                    if (!open && !pending) {
                        setRemoving(null);
                    }
                }}
                title="Remove from this property?"
                description="They stay on file as a customer. The property keeps its other people, and always needs one owner."
                confirmLabel="Remove"
                confirmVariant="destructive"
                loading={pending}
                error={removeError}
                finalFocus={removeDone ? headingRef : undefined}
                onConfirm={confirmRemove}
            >
                <p className={`text-sm ${MUTED}`}>
                    {removing === null ? null : `${removing.full_name} · ${removing.role_label}`}
                </p>
            </CrudDialog>
        </Card>
    );
}

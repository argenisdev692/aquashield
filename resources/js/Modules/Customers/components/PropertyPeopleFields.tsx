/**
 * Who a new property starts with: one place per role, so there is nothing to
 * add or reorder and no role can be chosen twice. The rules are the server's;
 * this only keeps the draft honest and says so in words.
 */
import { useId, useState } from 'react';
import { Button } from '@/Components/ui/button';
import type { Option } from '../definitions';
import { isPropertyRole, type PropertyPerson } from '../schemas/property';
import CustomerPickerDialog from './CustomerPickerDialog';

interface PropertyPeopleFieldsProps {
    people: PropertyPerson[];
    roles: Option[];
    /** Customers already known by name (the one the form started from). */
    seed: Option[];
    disabled: boolean;
    canCreateCustomer: boolean;
    /** Resolves `customers.0.role` style paths: the client schema and the 422 bag. */
    errorFor: (field: string) => string | undefined;
    onChange: (people: PropertyPerson[]) => void;
}

export default function PropertyPeopleFields({
    people,
    roles,
    seed,
    disabled,
    canCreateCustomer,
    errorFor,
    onChange,
}: PropertyPeopleFieldsProps) {
    const groupId = useId();
    const [names, setNames] = useState<Record<string, string>>(() =>
        Object.fromEntries(seed.map((option) => [option.value, option.label])),
    );
    const [picking, setPicking] = useState<Option | null>(null);

    const others = (role: string): PropertyPerson[] =>
        people.filter((person) => person.role !== role);

    // A place prints its own problem, so the roll-up of it is not repeated under the list.
    const listError = errorFor('customers');
    const onAPlace = people.some((_, index) =>
        [
            errorFor(`customers.${index}.customer_uuid`),
            errorFor(`customers.${index}.role`),
        ].includes(listError),
    );

    const pick = (option: Option): void => {
        const role = picking?.value ?? null;

        if (isPropertyRole(role)) {
            setNames((known) => ({ ...known, [option.value]: option.label }));
            onChange([...others(role), { customer_uuid: option.value, role }]);
            setPicking(null);
        }
    };

    return (
        <div className="flex flex-col gap-3">
            <p className="text-xs text-surface-600 dark:text-surface-300">
                An owner is required. A co-owner and an additional signer can be added now or later.
            </p>
            {/* Focusable: the error summary sends "People" here. */}
            <ul
                data-field="customers"
                tabIndex={-1}
                aria-label="People"
                className="flex flex-col gap-3 rounded-xl transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
            >
                {roles.map((role) => {
                    const index = people.findIndex((person) => person.role === role.value);
                    const person = people[index];
                    const field = `customers.${index}.customer_uuid`;
                    const error =
                        person === undefined
                            ? undefined
                            : (errorFor(field) ?? errorFor(`customers.${index}.role`));
                    const titleId = `${groupId}-${role.value}`;
                    const place = role.label.toLowerCase();

                    return (
                        <li key={role.value}>
                            <div
                                role="group"
                                aria-labelledby={titleId}
                                className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-aq-shell-line p-3"
                            >
                                <span className="min-w-0">
                                    <span
                                        id={titleId}
                                        className="block text-xs font-semibold text-surface-700 dark:text-surface-200"
                                    >
                                        {role.label}
                                        {role.value === 'owner' ? ' (required)' : ' (optional)'}
                                    </span>
                                    <span className="block text-sm font-medium wrap-anywhere text-surface-900 dark:text-surface-0">
                                        {person === undefined
                                            ? 'Nobody yet'
                                            : (names[person.customer_uuid] ?? 'Selected customer')}
                                    </span>
                                </span>
                                <span className="flex gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={disabled}
                                        data-field={person === undefined ? undefined : field}
                                        aria-label={`${person === undefined ? 'Choose' : 'Change'} ${place}`}
                                        onClick={() => setPicking(role)}
                                    >
                                        {person === undefined ? 'Choose' : 'Change'}
                                    </Button>
                                    {person === undefined ? null : (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            disabled={disabled}
                                            aria-label={`Remove ${place}`}
                                            onClick={(event) => {
                                                // This button goes: land on the one that fills the place again.
                                                event.currentTarget.parentElement
                                                    ?.querySelector('button')
                                                    ?.focus();
                                                onChange(others(role.value));
                                            }}
                                        >
                                            Remove
                                        </Button>
                                    )}
                                </span>
                                {error === undefined ? null : (
                                    <p
                                        data-error-for={field}
                                        role="alert"
                                        className="w-full text-sm text-aq-danger-strong"
                                    >
                                        {error}
                                    </p>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ul>

            {listError === undefined || onAPlace ? null : (
                <p
                    data-error-for="customers"
                    role="alert"
                    className="text-sm text-aq-danger-strong"
                >
                    {listError}
                </p>
            )}

            {picking === null ? null : (
                <CustomerPickerDialog
                    title={`Choose ${picking.label.toLowerCase()}`}
                    excluded={others(picking.value).map((person) => person.customer_uuid)}
                    canCreate={canCreateCustomer}
                    onPick={pick}
                    onClose={() => setPicking(null)}
                />
            )}
        </div>
    );
}

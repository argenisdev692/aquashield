/**
 * Who a new property starts with: one row per person, each a customer picked by
 * name and the role they hold. The rule that matters ("at least one owner") is
 * the server's; this only keeps the draft honest and says so in words.
 *
 * Rows carry a stable key of their own, because the picker keeps the label of
 * the customer it shows. Keyed by position, removing the first row would hand
 * its customer to the second row's picker, which would then show a raw id.
 */
import { Plus, Trash2 } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { FilterSelectField, SelectField, type SelectOption } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { searchCustomers } from '../hooks/searchCustomers';
import { MAX_PEOPLE_ON_CREATE, type Option } from '../definitions';
import { isPropertyRole, type PropertyPerson } from '../schemas/property';

interface PropertyPeopleFieldsProps {
    people: PropertyPerson[];
    roles: Option[];
    /** Customers the picker already knows by name (the one the form started from). */
    seed: SelectOption[];
    disabled: boolean;
    /** Resolves `customers.0.role` style paths: the client schema and the 422 bag. */
    errorFor: (field: string) => string | undefined;
    onChange: (people: PropertyPerson[]) => void;
    onBlur: () => void;
}

export default function PropertyPeopleFields({
    people,
    roles,
    seed,
    disabled,
    errorFor,
    onChange,
    onBlur,
}: PropertyPeopleFieldsProps) {
    const groupId = useId();
    const [rows, setRows] = useState(() => ({
        keys: people.map((_, index) => index),
        next: people.length,
    }));

    const chosen = new Set(
        people.map((person) => person.customer_uuid).filter((uuid) => uuid !== ''),
    );
    const full = people.length >= MAX_PEOPLE_ON_CREATE;
    const limitId = `${groupId}-limit`;
    const listRef = useRef<HTMLUListElement>(null);
    // A removed row takes the focused button with it: land on a neighbouring row.
    const focusRow = useRef<number | null>(null);

    useEffect(() => {
        if (focusRow.current === null) {
            return;
        }

        const rowGroups = listRef.current?.querySelectorAll<HTMLElement>('li > [role="group"]');
        rowGroups?.[focusRow.current]?.focus();
        focusRow.current = null;
    }, [people.length]);

    // A row prints its own problem, so the roll-up of it is not repeated under the list.
    const listError = errorFor('customers');
    const onARow = people.some((_, index) =>
        [
            errorFor(`customers.${index}.customer_uuid`),
            errorFor(`customers.${index}.role`),
        ].includes(listError),
    );
    const roleOptions = roles.map((role) => ({ value: role.value, label: role.label }));

    const update = (index: number, patch: Partial<PropertyPerson>): void => {
        onChange(people.map((person, at) => (at === index ? { ...person, ...patch } : person)));
    };

    const add = (): void => {
        if (full) {
            return;
        }

        // The next person is rarely a second owner: start from the likelier role.
        onChange([...people, { customer_uuid: '', role: 'co-owner' }]);
        setRows((current) => ({ keys: [...current.keys, current.next], next: current.next + 1 }));
    };

    const remove = (index: number): void => {
        if (people.length <= 1) {
            return;
        }

        focusRow.current = Math.max(0, index - 1);
        onChange(people.filter((_, at) => at !== index));
        setRows((current) => ({ ...current, keys: current.keys.filter((_, at) => at !== index) }));
    };

    // A person already on the list is not offered again; the one in this row stays.
    const searchFor = (index: number) => async (query: string, signal: AbortSignal) => {
        const own = people[index]?.customer_uuid ?? '';
        const found = await searchCustomers(query, signal);

        return found.filter(
            (option) => String(option.value) === own || !chosen.has(String(option.value)),
        );
    };

    return (
        <div className="flex flex-col gap-4">
            <ul ref={listRef} className="flex flex-col gap-3">
                {people.map((person, index) => {
                    const key = rows.keys[index] ?? index;
                    const titleId = `${groupId}-person-${key}`;

                    return (
                        <li key={key}>
                            <div
                                role="group"
                                aria-labelledby={titleId}
                                tabIndex={-1}
                                className="flex flex-col gap-3 rounded-xl border border-aq-shell-line p-3 transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none sm:p-4"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <span
                                        id={titleId}
                                        className="text-xs font-semibold text-surface-700 dark:text-surface-200"
                                    >
                                        Person {index + 1}
                                    </span>
                                    {people.length > 1 ? (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            disabled={disabled}
                                            onClick={() => remove(index)}
                                            aria-label={`Remove person ${index + 1}`}
                                        >
                                            <Trash2 className="size-4" aria-hidden="true" />
                                            Remove
                                        </Button>
                                    ) : null}
                                </div>

                                <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_13rem]">
                                    <FilterSelectField
                                        label="Customer"
                                        name={`customers.${index}.customer_uuid`}
                                        value={
                                            person.customer_uuid === ''
                                                ? null
                                                : person.customer_uuid
                                        }
                                        onChange={(value) =>
                                            update(index, {
                                                customer_uuid: value === null ? '' : String(value),
                                            })
                                        }
                                        onBlur={onBlur}
                                        fetcher={searchFor(index)}
                                        options={seed}
                                        placeholder="Search customers…"
                                        searchPlaceholder="Type a name…"
                                        emptyText="No customers found. Add them first from the Customers screen."
                                        error={errorFor(`customers.${index}.customer_uuid`)}
                                        disabled={disabled}
                                        clearable={false}
                                        required
                                    />
                                    <SelectField
                                        label="Role"
                                        name={`customers.${index}.role`}
                                        value={person.role}
                                        onChange={(value) => {
                                            if (isPropertyRole(value)) {
                                                update(index, { role: value });
                                            }
                                        }}
                                        onBlur={onBlur}
                                        options={roleOptions}
                                        error={errorFor(`customers.${index}.role`)}
                                        disabled={disabled}
                                        required
                                    />
                                </div>
                            </div>
                        </li>
                    );
                })}
            </ul>

            <div className="flex flex-wrap items-center justify-between gap-3">
                <p id={limitId} className="text-xs text-surface-600 dark:text-surface-300">
                    {full
                        ? `A new property starts with at most ${MAX_PEOPLE_ON_CREATE} people. Add more from the property once it is created.`
                        : 'At least one owner is required. Co-owners and additional signers can be added now or later from the property.'}
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="lg"
                    disabled={disabled || full}
                    // The button just pressed keeps the focus when it reaches the limit.
                    focusableWhenDisabled
                    aria-describedby={limitId}
                    onClick={add}
                >
                    <Plus className="size-4" aria-hidden="true" />
                    Add another person
                </Button>
            </div>

            {listError === undefined || onARow ? null : (
                <p
                    data-error-for="customers"
                    role="alert"
                    className="text-sm text-aq-danger-strong"
                >
                    {listError}
                </p>
            )}
        </div>
    );
}

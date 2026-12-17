/**
 * Choose the customer for one place on a property, or add that person on the
 * spot. It writes nothing to the property: the caller decides what the choice
 * means. Mount it only while choosing, so one instance is one attempt. Two
 * views in one dialog, never a dialog on a dialog; a bottom sheet on a phone.
 */
import { UserPlus } from 'lucide-react';
import { useState } from 'react';
import { FormAlert, FormDialog, PersonNameField, PhoneField, TextField } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { useZodForm } from '@/lib/forms';
import { HttpRequestError } from '@/lib/http';
import type { Option } from '../definitions';
import { createCustomer } from '../hooks/createCustomer';
import { useCustomerSearch } from '../hooks/useCustomerSearch';
import { quickCustomerSchema } from '../schemas/customer';

const SHEET_ON_PHONES =
    'sm:max-w-lg max-sm:top-auto max-sm:bottom-0 max-sm:left-0 max-sm:max-w-full max-sm:translate-x-0 max-sm:translate-y-0 max-sm:rounded-b-none';

const BLANK = { first_name: '', last_name: '', email: '', cell_phone: '' };

interface Refusal {
    fields: Readonly<Record<string, string>>;
    message: string | null;
}

const NO_REFUSAL: Refusal = { fields: {}, message: null };

const refusalOf = (caught: unknown): Refusal => {
    if (!(caught instanceof HttpRequestError)) {
        return { fields: {}, message: 'The customer could not be saved. Try again.' };
    }

    return Object.keys(caught.fieldErrors).length > 0
        ? { fields: caught.fieldErrors, message: null }
        : { fields: {}, message: caught.message };
};

interface CustomerPickerDialogProps {
    title: string;
    description?: string;
    submitLabel?: string;
    /** Customers already on the property: they are not offered again. */
    excluded: readonly string[];
    /** The caller's write is in flight. */
    processing?: boolean;
    /** The caller's write was refused. */
    failure?: string | null;
    /** May add a customer (CREATE_CUSTOMER). */
    canCreate: boolean;
    onPick: (option: Option) => void;
    onClose: () => void;
}

export default function CustomerPickerDialog({
    title,
    description,
    submitLabel = 'Choose',
    excluded,
    processing = false,
    failure = null,
    canCreate,
    onPick,
    onClose,
}: CustomerPickerDialogProps) {
    const [creating, setCreating] = useState(false);
    const [term, setTerm] = useState('');
    const [chosen, setChosen] = useState<string | null>(null);
    const [added, setAdded] = useState<Option | null>(null);
    const [attempts, setAttempts] = useState(0);
    const [missing, setMissing] = useState(false);
    const [saving, setSaving] = useState(false);
    const [refusal, setRefusal] = useState<Refusal>(NO_REFUSAL);
    const { options, searching, failed } = useCustomerSearch(term);
    const { form, errors, submit, submitAttempts, touch, setField, setFields } = useZodForm({
        initial: BLANK,
        schema: quickCustomerSchema,
    });

    // The person just added leads the list, whatever the search has caught up with.
    const offered = [
        ...(added === null ? [] : [added]),
        ...options.filter((option) => option.value !== added?.value),
    ].filter((option) => !excluded.includes(option.value));
    // A choice that left the list is not a choice any more: it cannot be seen.
    const selected = offered.find((option) => option.value === chosen);

    const change = (field: keyof typeof BLANK, value: string): void => {
        setRefusal(NO_REFUSAL);
        setField(field, value);
    };

    const create = (): void => {
        setSaving(true);
        setRefusal(NO_REFUSAL);
        void createCustomer(form.data)
            .then((person) => {
                setAdded(person);
                setChosen(person.value);
                setMissing(false);
                setTerm('');
                setFields(BLANK);
                setCreating(false);
            })
            .catch((caught: unknown) => setRefusal(refusalOf(caught)))
            .finally(() => setSaving(false));
    };

    const onSubmit = (): void => {
        if (creating) {
            submit(create);

            return;
        }

        setAttempts((count) => count + 1);

        if (selected === undefined) {
            setMissing(true);

            return;
        }

        onPick(selected);
    };

    return (
        <FormDialog
            open
            title={creating ? 'New customer' : title}
            description={
                creating ? 'They are saved as a customer and selected for you.' : description
            }
            form={{
                processing: processing || saving,
                isDirty: false,
                submitAttempts: creating ? submitAttempts : attempts,
            }}
            errors={
                creating
                    ? { ...refusal.fields, ...errors }
                    : missing
                      ? { customer: 'Choose a customer from the list.' }
                      : {}
            }
            guardDirty={false}
            submitLabel={creating ? 'Create and select' : submitLabel}
            cancelLabel={creating ? 'Back' : 'Cancel'}
            contentClassName={SHEET_ON_PHONES}
            onSubmit={onSubmit}
            onOpenChange={(open) => {
                if (open || saving) {
                    return;
                }

                if (creating) {
                    setCreating(false);
                } else {
                    onClose();
                }
            }}
        >
            {creating ? (
                <>
                    <FormAlert message={refusal.message} />
                    <div className="grid gap-3 sm:grid-cols-2">
                        <PersonNameField
                            name="first_name"
                            label="First name"
                            value={form.data.first_name}
                            error={refusal.fields.first_name ?? errors.first_name}
                            disabled={saving}
                            onBlur={() => touch('first_name')}
                            onChange={(value) => change('first_name', value)}
                            autoFocus
                            required
                        />
                        <PersonNameField
                            name="last_name"
                            label="Last name"
                            value={form.data.last_name}
                            error={refusal.fields.last_name ?? errors.last_name}
                            disabled={saving}
                            onBlur={() => touch('last_name')}
                            onChange={(value) => change('last_name', value)}
                        />
                    </div>
                    <TextField
                        name="email"
                        label="Email"
                        type="email"
                        value={form.data.email}
                        error={refusal.fields.email ?? errors.email}
                        disabled={saving}
                        onBlur={() => touch('email')}
                        onChange={(value) => change('email', value)}
                        autoCapitalize="none"
                        required
                    />
                    <PhoneField
                        name="cell_phone"
                        label="Cell phone"
                        value={form.data.cell_phone}
                        error={refusal.fields.cell_phone ?? errors.cell_phone}
                        disabled={saving}
                        onBlur={() => touch('cell_phone')}
                        onChange={(value) => change('cell_phone', value)}
                        country="US"
                    />
                </>
            ) : (
                <>
                    <FormAlert message={failure} />
                    <TextField
                        name="customer_search"
                        label="Search customers"
                        type="search"
                        value={term}
                        onChange={setTerm}
                        autoFocus
                    />
                    <fieldset>
                        <legend className="sr-only">Results</legend>
                        {failed ? (
                            <p role="alert" className="text-sm text-aq-danger-strong">
                                The search could not be completed. Keep typing to try again.
                            </p>
                        ) : (
                            <p
                                role="status"
                                className="min-h-5 text-sm text-surface-600 dark:text-surface-300"
                            >
                                {searching
                                    ? 'Searching…'
                                    : offered.length === 0
                                      ? 'No customers found.'
                                      : ''}
                            </p>
                        )}
                        <ul
                            className="flex max-h-56 flex-col gap-1 overflow-y-auto"
                            aria-busy={searching || undefined}
                        >
                            {offered.map((option) => (
                                <li key={option.value}>
                                    <label className="flex cursor-pointer items-start gap-3 rounded-lg px-3 py-2 transition-colors duration-150 hover:bg-surface-100 has-checked:bg-aq-accent/10 motion-reduce:transition-none dark:hover:bg-surface-800">
                                        <input
                                            type="radio"
                                            name="customer"
                                            className="mt-1 size-4 shrink-0 accent-aq-accent"
                                            value={option.value}
                                            checked={chosen === option.value}
                                            onChange={() => {
                                                setChosen(option.value);
                                                setMissing(false);
                                            }}
                                        />
                                        <span className="min-w-0 text-sm font-medium wrap-anywhere text-surface-900 dark:text-surface-0">
                                            {option.label}
                                        </span>
                                    </label>
                                </li>
                            ))}
                        </ul>
                    </fieldset>
                    {canCreate ? (
                        <Button
                            type="button"
                            variant="ghost"
                            disabled={processing}
                            onClick={() => setCreating(true)}
                        >
                            <UserPlus className="size-4" aria-hidden="true" />
                            Create new customer
                        </Button>
                    ) : null}
                </>
            )}
        </FormDialog>
    );
}

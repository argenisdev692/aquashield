/**
 * Choose the customer for one place on a property, or add that person on the
 * spot. It writes nothing to the property: the caller decides what the choice
 * means. Mount it only while choosing, so one instance is one attempt. Two
 * views in one dialog, never a dialog on a dialog; a bottom sheet on a phone.
 *
 * The choice is a searchable select, not a list: the customers stay behind a
 * popover that scrolls by itself, so a hundred of them never stretch the
 * dialog. The select owns the search (debounced, the superseded request
 * aborted, a failed list says so and can be retried).
 */
import { UserPlus } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    FilterSelectField,
    FormAlert,
    FormDialog,
    PersonNameField,
    PhoneField,
    TextField,
    type SelectOption,
} from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { useZodForm } from '@/lib/forms';
import { HttpRequestError } from '@/lib/http';
import { httpErrorCopy } from '@/lib/inertia-errors';
import type { Option } from '../definitions';
import { createCustomer } from '../hooks/createCustomer';
import { searchCustomers } from '../hooks/searchCustomers';
import { quickCustomerSchema } from '../schemas/customer';

const SHEET_ON_PHONES =
    'sm:max-w-lg max-sm:top-auto max-sm:bottom-0 max-sm:left-0 max-sm:max-w-full max-sm:translate-x-0 max-sm:translate-y-0 max-sm:rounded-b-none';

const BLANK = { first_name: '', last_name: '', email: '', cell_phone: '' };

const MISSING_CHOICE = 'Choose a customer from the list.';

interface Refusal {
    fields: Readonly<Record<string, string>>;
    message: string | null;
}

const NO_REFUSAL: Refusal = { fields: {}, message: null };

const refusalOf = (caught: unknown): Refusal => {
    if (!(caught instanceof HttpRequestError)) {
        return { fields: {}, message: 'The customer could not be saved. Try again.' };
    }

    if (Object.keys(caught.fieldErrors).length > 0) {
        return { fields: caught.fieldErrors, message: null };
    }

    // A status the server answered is explained in the app's own words (a 419 or
    // a 403 would otherwise show the framework's sentence); a timeout or a
    // dropped connection (status 0) already carries ours.
    return {
        fields: {},
        message: caught.status > 0 ? httpErrorCopy(caught.status) : caught.message,
    };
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
    const [chosen, setChosen] = useState<Option | null>(null);
    const [attempts, setAttempts] = useState(0);
    const [missing, setMissing] = useState(false);
    const [saving, setSaving] = useState(false);
    const [refusal, setRefusal] = useState<Refusal>(NO_REFUSAL);
    // The select reports a value; the caller wants the name with it.
    const labels = useRef(new Map<string, string>());
    const { form, errors, submit, submitAttempts, touch, setField, setFields } = useZodForm({
        initial: BLANK,
        schema: quickCustomerSchema,
    });

    const find = async (query: string, signal: AbortSignal): Promise<SelectOption[]> => {
        const found = (await searchCustomers(query, signal)).filter(
            (option) => !excluded.includes(String(option.value)),
        );

        for (const option of found) {
            labels.current.set(String(option.value), option.label);
        }

        return found;
    };

    const choose = (value: string | number | null): void => {
        setMissing(false);

        if (value === null) {
            setChosen(null);

            return;
        }

        const key = String(value);
        setChosen({ value: key, label: labels.current.get(key) ?? key });
    };

    const change = (field: keyof typeof BLANK, value: string): void => {
        setRefusal(NO_REFUSAL);
        setField(field, value);
    };

    const create = (): void => {
        setSaving(true);
        setRefusal(NO_REFUSAL);
        void createCustomer(form.data)
            .then((person) => {
                labels.current.set(person.value, person.label);
                setChosen(person);
                setMissing(false);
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

        if (chosen === null) {
            setMissing(true);

            return;
        }

        onPick(chosen);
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
                      ? { customer: MISSING_CHOICE }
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
                            required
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
                        required
                    />
                </>
            ) : (
                <>
                    <FormAlert message={failure} />
                    <FilterSelectField
                        name="customer"
                        label="Customer"
                        value={chosen?.value ?? null}
                        onChange={choose}
                        fetcher={find}
                        // Names the person just added, whatever the search has caught up with.
                        options={chosen === null ? undefined : [chosen]}
                        error={missing ? MISSING_CHOICE : undefined}
                        placeholder="Choose a customer"
                        searchPlaceholder="Search customers…"
                        emptyText="No customers found."
                        disabled={processing}
                        clearable={false}
                        required
                    />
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

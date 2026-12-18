/**
 * Choose an existing customer or type a new one for a place on the claim. It
 * writes nothing: a new person is kept in the claim draft and registered by the
 * server together with the claim. Mount it only while choosing.
 */
import { useState } from 'react';
import {
    FilterSelectField,
    FormDialog,
    PersonNameField,
    PhoneField,
    TextField,
    type SelectOption,
} from '@/Components/Forms';
import { useZodForm } from '@/lib/forms';
import { searchClaimOptions } from '../hooks/claimRequests';
import { newPersonSchema, type NewPerson, type PersonChoice } from '../schemas/claim';
import ChoiceToggle from './ChoiceToggle';

const BLANK: NewPerson = { first_name: '', last_name: '', email: '', cell_phone: '' };
const MISSING = 'Choose a customer from the list.';

type Mode = 'existing' | 'new';

interface PersonDialogProps {
    title: string;
    /** The person in this place now. */
    current: PersonChoice | null;
    /** Customers already in another place: they are not offered again. */
    excluded: readonly string[];
    /** An update can only pick existing customers. */
    allowNew?: boolean;
    onPick: (person: PersonChoice) => void;
    onClose: () => void;
}

export default function PersonDialog({
    title,
    current,
    excluded,
    allowNew = true,
    onPick,
    onClose,
}: PersonDialogProps) {
    const [mode, setMode] = useState<Mode>(
        current?.draft === null || !allowNew ? 'existing' : 'new',
    );
    const [chosen, setChosen] = useState<SelectOption | null>(
        current !== null && current.draft === null
            ? { value: current.uuid, label: current.label }
            : null,
    );
    const [found, setFound] = useState<SelectOption[]>([]);
    const [attempts, setAttempts] = useState(0);
    const [missing, setMissing] = useState(false);
    const { form, errors, submit, submitAttempts, touch, setField } = useZodForm({
        initial: current?.draft ?? BLANK,
        schema: newPersonSchema,
    });

    const search = async (query: string, signal: AbortSignal): Promise<SelectOption[]> => {
        const options = (await searchClaimOptions('customers', query, signal)).filter(
            (option) => !excluded.includes(String(option.value)),
        );
        setFound(options);

        return options;
    };

    const choose = (value: string | number | null): void => {
        setMissing(false);
        setChosen(
            value === null
                ? null
                : (found.find((option) => option.value === value) ?? {
                      value,
                      label: String(value),
                  }),
        );
    };

    const onSubmit = (): void => {
        if (mode === 'new') {
            submit(() => {
                const draft = newPersonSchema.parse(form.data);
                onPick({ uuid: '', draft, label: `${draft.first_name} ${draft.last_name}` });
            });

            return;
        }

        setAttempts((count) => count + 1);

        if (chosen === null) {
            setMissing(true);

            return;
        }

        onPick({ uuid: String(chosen.value), draft: null, label: chosen.label });
    };

    return (
        <FormDialog
            open
            title={title}
            description={
                mode === 'new'
                    ? 'A new customer is saved together with the claim.'
                    : 'Search your customers by name.'
            }
            form={{
                processing: false,
                isDirty: false,
                submitAttempts: mode === 'new' ? submitAttempts : attempts,
            }}
            errors={mode === 'new' ? errors : missing ? { customer: MISSING } : {}}
            guardDirty={false}
            submitLabel={mode === 'new' ? 'Add customer' : 'Choose'}
            onSubmit={onSubmit}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            {allowNew ? (
                <ChoiceToggle<Mode>
                    label="Customer source"
                    value={mode}
                    options={[
                        { value: 'existing', label: 'Existing customer' },
                        { value: 'new', label: 'New customer' },
                    ]}
                    onChange={setMode}
                />
            ) : null}

            {mode === 'existing' ? (
                <FilterSelectField
                    name="customer"
                    label="Customer"
                    value={chosen?.value ?? null}
                    onChange={choose}
                    fetcher={search}
                    options={chosen === null ? undefined : [chosen]}
                    error={missing ? MISSING : undefined}
                    placeholder="Choose a customer"
                    searchPlaceholder="Search customers…"
                    emptyText="No customers found."
                    clearable={false}
                    required
                />
            ) : (
                <>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <PersonNameField
                            name="first_name"
                            label="First name"
                            value={form.data.first_name}
                            error={errors.first_name}
                            onBlur={() => touch('first_name')}
                            onChange={(value) => setField('first_name', value)}
                            required
                        />
                        <PersonNameField
                            name="last_name"
                            label="Last name"
                            value={form.data.last_name}
                            error={errors.last_name}
                            onBlur={() => touch('last_name')}
                            onChange={(value) => setField('last_name', value)}
                            required
                        />
                    </div>
                    <TextField
                        name="email"
                        label="Email address"
                        type="email"
                        value={form.data.email}
                        error={errors.email}
                        onBlur={() => touch('email')}
                        onChange={(value) => setField('email', value)}
                        autoCapitalize="none"
                        required
                    />
                    <PhoneField
                        name="cell_phone"
                        label="Mobile phone"
                        value={form.data.cell_phone}
                        error={errors.cell_phone}
                        onBlur={() => touch('cell_phone')}
                        onChange={(value) => setField('cell_phone', value)}
                        country="US"
                        required
                    />
                </>
            )}
        </FormDialog>
    );
}

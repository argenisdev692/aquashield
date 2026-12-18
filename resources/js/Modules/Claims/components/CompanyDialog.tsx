/**
 * One dialog for the three companies of a claim: pick a listed one, or type one
 * that is not listed. A new company is registered by the server together with
 * the claim, and a name that already exists is reused. Mount it only while
 * choosing.
 */
import { useState } from 'react';
import {
    FilterSelectField,
    FormDialog,
    PhoneField,
    TextField,
    type SelectOption,
} from '@/Components/Forms';
import { useZodForm } from '@/lib/forms';
import type { CompanyKind } from '../definitions';
import { searchClaimOptions } from '../hooks/claimRequests';
import { newCompanySchema, type CompanyChoice, type NewCompany } from '../schemas/claim';
import ChoiceToggle from './ChoiceToggle';

const BLANK: NewCompany = { name: '', phone: '', email: '', website: '', address: '' };
const MISSING = 'Choose a company from the list.';

type Mode = 'existing' | 'new';

interface CompanyDialogProps {
    kind: CompanyKind;
    current: CompanyChoice | null;
    onPick: (company: CompanyChoice) => void;
    onClose: () => void;
}

export default function CompanyDialog({ kind, current, onPick, onClose }: CompanyDialogProps) {
    const [mode, setMode] = useState<Mode>(
        current === null || current.draft === null ? 'existing' : 'new',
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
        schema: newCompanySchema,
    });
    const noun = kind.label.toLowerCase();

    const search = async (query: string, signal: AbortSignal): Promise<SelectOption[]> => {
        const options = await searchClaimOptions(kind.options, query, signal);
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
                const draft = newCompanySchema.parse(form.data);
                onPick({ uuid: '', draft, label: draft.name });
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
            title={kind.label}
            description={
                mode === 'new'
                    ? 'The company is added to the list when the claim is saved.'
                    : `Search the listed ${noun}, or add one that is missing.`
            }
            form={{
                processing: false,
                isDirty: false,
                submitAttempts: mode === 'new' ? submitAttempts : attempts,
            }}
            errors={mode === 'new' ? errors : missing ? { company: MISSING } : {}}
            guardDirty={false}
            submitLabel={mode === 'new' ? 'Add company' : 'Choose'}
            onSubmit={onSubmit}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <ChoiceToggle<Mode>
                label="Company source"
                value={mode}
                options={[
                    { value: 'existing', label: 'Listed company' },
                    { value: 'new', label: 'Not listed' },
                ]}
                onChange={setMode}
            />

            {mode === 'existing' ? (
                <FilterSelectField
                    name="company"
                    label={kind.label}
                    value={chosen?.value ?? null}
                    onChange={choose}
                    fetcher={search}
                    options={chosen === null ? undefined : [chosen]}
                    error={missing ? MISSING : undefined}
                    placeholder="Choose a company"
                    searchPlaceholder="Search companies…"
                    emptyText="Not listed. Switch to “Not listed” to add it."
                    clearable={false}
                    required
                />
            ) : (
                <>
                    <TextField
                        name="name"
                        label="Company name"
                        value={form.data.name}
                        error={errors.name}
                        onBlur={() => touch('name')}
                        onChange={(value) => setField('name', value)}
                        maxLength={255}
                        required
                    />
                    <div className="grid gap-3 sm:grid-cols-2">
                        <PhoneField
                            name="phone"
                            label="Phone"
                            value={form.data.phone}
                            error={errors.phone}
                            onBlur={() => touch('phone')}
                            onChange={(value) => setField('phone', value)}
                            country="US"
                        />
                        <TextField
                            name="email"
                            label="Email"
                            type="email"
                            value={form.data.email}
                            error={errors.email}
                            onBlur={() => touch('email')}
                            onChange={(value) => setField('email', value)}
                            autoCapitalize="none"
                        />
                    </div>
                    <TextField
                        name="website"
                        label="Website"
                        type="url"
                        value={form.data.website}
                        error={errors.website}
                        onBlur={() => touch('website')}
                        onChange={(value) => setField('website', value)}
                        placeholder="https://"
                        autoCapitalize="none"
                        maxLength={255}
                    />
                    <TextField
                        name="address"
                        label="Address"
                        value={form.data.address}
                        error={errors.address}
                        onBlur={() => touch('address')}
                        onChange={(value) => setField('address', value)}
                        maxLength={1000}
                    />
                </>
            )}
        </FormDialog>
    );
}

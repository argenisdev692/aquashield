/**
 * Create and edit share one form: the fields of Form W-9 (Rev. March 2024), in
 * the order the paper form asks them. Every field is optional until the form is
 * signed, so a draft can be saved half done.
 *
 * The taxpayer number is write-only. The server sends it back masked, never
 * whole, so an existing number is kept or replaced, never edited. A new version
 * starts as a copy of the signed one, number included.
 */
import { router } from '@inertiajs/react';
import { LockKeyhole } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    FormAlert,
    FormErrorSummary,
    RadioGroupField,
    SelectField,
    StickyFormBar,
    SwitchField,
    TextareaField,
    TextField,
    UnsavedChangesDialog,
} from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { useFocusOnRejection, useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { useNavigationGuard } from '@/lib/leave-guard';
import {
    draftsUrl,
    formatTin,
    formUrl,
    LLC_CLASSIFICATIONS,
    payeeUrl,
    TAX_CLASSIFICATIONS,
    TIN_TYPE_LABEL,
    TIN_TYPES,
    type Payee,
    type W9Form,
} from '../definitions';
import { w9Form, w9Payload, w9Schema } from '../schemas/w9';

const LABELS: Record<string, string> = {
    name: 'Name',
    business_name: 'Business name',
    tax_classification: 'Tax classification',
    llc_classification: 'LLC tax classification',
    other_classification: 'Other classification',
    has_foreign_partners: 'Foreign partners, owners or beneficiaries',
    exempt_payee_code: 'Exempt payee code',
    fatca_code: 'FATCA exemption code',
    address: 'Address',
    address_2: 'Address line 2',
    city: 'City',
    state: 'State',
    zip_code: 'ZIP code',
    requester_name_address: 'Requester’s name and address',
    account_numbers: 'Account numbers',
    tin_type: 'Type of number',
    tin: 'Taxpayer identification number',
    backup_withholding: 'Backup withholding',
    // Refusals the server words for the whole draft rather than for one field.
    payee: 'Payee',
    status: 'Status',
};

interface W9EditorProps {
    payee: Payee;
    /** The draft being edited. Without it, a new draft is started. */
    draft?: W9Form;
}

export default function W9Editor({ payee, draft }: W9EditorProps) {
    const editing = draft !== undefined;
    // A new version starts from the signed one.
    const source = draft ?? payee.current_form;
    const { form, errors, submit, submitAttempts, touch, setField, setFields } = useZodForm({
        initial: w9Form(source),
        schema: w9Schema,
    });
    const [submitError, setSubmitError] = useState<string | null>(null);
    const alertsRef = useRef<HTMLDivElement>(null);

    useUnsavedChangesWarning(form.isDirty);
    const navigationGuard = useNavigationGuard(form.isDirty);
    useFocusOnRejection(form.processing, alertsRef);

    const data = form.data;
    const storedType = source?.tin_type ?? null;
    const storedMask = source?.masked_tin ?? null;
    const isLlc = data.tax_classification === 'llc';
    const cancelHref = payeeUrl(payee.uuid);
    const disabled = form.processing;

    const field = (name: keyof typeof data & string) => ({
        name,
        label: LABELS[name] ?? name,
        error: errors[name],
        disabled,
        onBlur: () => touch(name),
    });

    const onSubmit = (event: React.FormEvent): void => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        setSubmitError(null);
        submit(() => {
            // A 422 fills the fields. Anything else keeps the draft and says why.
            const { onHttpException, onNetworkError } = writeFailureHandlers(
                setSubmitError,
                'The draft could not be saved. Try again.',
            );
            const options = {
                preserveScroll: true,
                preserveState: 'errors' as const,
                onHttpException,
                onNetworkError,
            };

            form.transform(w9Payload);

            if (editing) {
                form.put(formUrl(draft.uuid), options);
            } else {
                form.post(draftsUrl(payee.uuid), options);
            }
        });
    };

    return (
        <>
            <form
                onSubmit={onSubmit}
                className="mx-auto flex max-w-5xl flex-col gap-6"
                noValidate
                inert={form.processing}
                aria-label={editing ? `Edit version ${draft.version}` : 'New W-9 draft'}
            >
                <div ref={alertsRef} className="flex flex-col gap-3 empty:hidden">
                    <FormAlert message={submitError} />
                    <FormErrorSummary
                        errors={errors}
                        labels={LABELS}
                        submitAttempts={submitAttempts}
                    />
                </div>

                {!editing && source !== null ? (
                    <p className="rounded-lg border border-aq-shell-line bg-surface-50 px-3 py-2 text-sm text-surface-700 dark:bg-surface-900 dark:text-surface-200">
                        This starts as a copy of version {source.version}, the signed form in force.
                        Change what the correction needs; the stored number is carried over.
                    </p>
                ) : null}

                <Card>
                    <CardHeader>
                        <CardTitle>Taxpayer</CardTitle>
                        <CardDescription>
                            Lines 1 and 2. The name as shown on the income tax return.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-5 lg:grid-cols-2">
                        <TextField
                            {...field('name')}
                            value={data.name}
                            onChange={(value) => setField('name', value)}
                            maxLength={255}
                            autoFocus={!editing}
                            autocomplete="off"
                            hint="Required to sign."
                        />
                        <TextField
                            {...field('business_name')}
                            value={data.business_name}
                            onChange={(value) => setField('business_name', value)}
                            maxLength={255}
                            autocomplete="off"
                            hint="Only if it differs from the name above."
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Federal tax classification</CardTitle>
                        <CardDescription>Line 3a: check one box.</CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-5">
                        <RadioGroupField
                            {...field('tax_classification')}
                            value={data.tax_classification === '' ? null : data.tax_classification}
                            onChange={(value) => {
                                const next =
                                    TAX_CLASSIFICATIONS.find((option) => option.value === value)
                                        ?.value ?? '';

                                setField('tax_classification', next);
                            }}
                            options={TAX_CLASSIFICATIONS.map((option) => ({ ...option }))}
                            hint="Required to sign."
                        />
                        {isLlc ? (
                            <SelectField
                                {...field('llc_classification')}
                                value={
                                    data.llc_classification === '' ? null : data.llc_classification
                                }
                                onChange={(value) => {
                                    const next =
                                        LLC_CLASSIFICATIONS.find((option) => option.value === value)
                                            ?.value ?? '';

                                    setField('llc_classification', next);
                                }}
                                options={LLC_CLASSIFICATIONS.map((option) => ({ ...option }))}
                                placeholder="Choose how the LLC is taxed"
                                hint="Required to sign an LLC."
                            />
                        ) : null}
                        {data.tax_classification === 'other' ? (
                            <TextField
                                {...field('other_classification')}
                                value={data.other_classification}
                                onChange={(value) => setField('other_classification', value)}
                                maxLength={255}
                                hint="Required to sign when “Other” is checked."
                            />
                        ) : null}
                        <SwitchField
                            {...field('has_foreign_partners')}
                            checked={data.has_foreign_partners}
                            onChange={(checked) => setField('has_foreign_partners', checked)}
                            description="Line 3b. For a partnership, trust or estate, or an LLC taxed as a partnership, that gives this form to an entity it holds an interest in."
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Exemptions</CardTitle>
                        <CardDescription>
                            Line 4. Only for an exempt payee or an account exempt from FATCA
                            reporting.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-5 lg:grid-cols-2">
                        <TextField
                            {...field('exempt_payee_code')}
                            value={data.exempt_payee_code}
                            onChange={(value) => setField('exempt_payee_code', value)}
                            maxLength={10}
                            autocomplete="off"
                        />
                        <TextField
                            {...field('fatca_code')}
                            value={data.fatca_code}
                            onChange={(value) => setField('fatca_code', value)}
                            maxLength={10}
                            autocomplete="off"
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Address</CardTitle>
                        <CardDescription>Lines 5 and 6. Required to sign.</CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-5 lg:grid-cols-2">
                        <TextField
                            {...field('address')}
                            value={data.address}
                            onChange={(value) => setField('address', value)}
                            maxLength={255}
                            autocomplete="address-line1"
                        />
                        <TextField
                            {...field('address_2')}
                            value={data.address_2}
                            onChange={(value) => setField('address_2', value)}
                            maxLength={255}
                            autocomplete="address-line2"
                        />
                        <TextField
                            {...field('city')}
                            value={data.city}
                            onChange={(value) => setField('city', value)}
                            maxLength={255}
                            autocomplete="address-level2"
                        />
                        <div className="grid grid-cols-2 gap-5">
                            <TextField
                                {...field('state')}
                                value={data.state}
                                onChange={(value) => setField('state', value)}
                                format={(value) =>
                                    value
                                        .replace(/[^a-zA-Z]/g, '')
                                        .slice(0, 2)
                                        .toUpperCase()
                                }
                                maxLength={2}
                                autocomplete="address-level1"
                                autoCapitalize="characters"
                                hint="Two letters."
                            />
                            <TextField
                                {...field('zip_code')}
                                value={data.zip_code}
                                onChange={(value) => setField('zip_code', value)}
                                maxLength={10}
                                inputMode="numeric"
                                autocomplete="postal-code"
                            />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Requester and accounts</CardTitle>
                        <CardDescription>
                            Line 7 and the requester box. Leave empty when they do not apply.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-5 lg:grid-cols-2">
                        <TextareaField
                            {...field('requester_name_address')}
                            value={data.requester_name_address}
                            onChange={(value) => setField('requester_name_address', value)}
                            rows={3}
                            maxLength={500}
                            hint="Who asked for this form."
                        />
                        <TextField
                            {...field('account_numbers')}
                            value={data.account_numbers}
                            onChange={(value) => setField('account_numbers', value)}
                            maxLength={255}
                            autocomplete="off"
                            hint="Optional. List the accounts this form is for."
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <LockKeyhole className="size-4" aria-hidden="true" />
                            Taxpayer identification number
                        </CardTitle>
                        <CardDescription>
                            Part I. It is stored encrypted and is never shown whole again, here or
                            in the history.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-5">
                        {data.number_mode === 'keep' ? (
                            <div className="flex flex-wrap items-center gap-3">
                                <p className="text-sm text-surface-800 dark:text-surface-100">
                                    Stored number:{' '}
                                    <span className="font-mono tabular-nums">{storedMask}</span>
                                    {storedType === null
                                        ? null
                                        : ` (${TIN_TYPE_LABEL[storedType]})`}
                                </p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={disabled}
                                    onClick={() =>
                                        setFields({ number_mode: 'replace', tin_type: '', tin: '' })
                                    }
                                >
                                    Replace the number
                                </Button>
                            </div>
                        ) : (
                            <>
                                <RadioGroupField
                                    {...field('tin_type')}
                                    value={data.tin_type === '' ? null : data.tin_type}
                                    onChange={(value) => {
                                        const next =
                                            TIN_TYPES.find((option) => option.value === value)
                                                ?.value ?? '';

                                        // The shape of the number follows its type.
                                        setFields({
                                            tin_type: next,
                                            tin: next === '' ? '' : formatTin(next)(data.tin),
                                        });
                                    }}
                                    options={TIN_TYPES.map((option) => ({ ...option }))}
                                    orientation="horizontal"
                                    required={data.number_mode === 'replace'}
                                />
                                <TextField
                                    {...field('tin')}
                                    value={data.tin}
                                    onChange={(value) => setField('tin', value)}
                                    format={formatTin(data.tin_type === '' ? 'ssn' : data.tin_type)}
                                    inputMode="numeric"
                                    autocomplete="off"
                                    spellCheck={false}
                                    maxLength={11}
                                    required={data.number_mode === 'replace'}
                                    placeholder={
                                        data.tin_type === 'ein' ? '12-3456789' : '123-45-6789'
                                    }
                                    hint="Nine digits. Required to sign."
                                />
                                {data.number_mode === 'replace' ? (
                                    <div>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            disabled={disabled}
                                            onClick={() =>
                                                setFields({
                                                    number_mode: 'keep',
                                                    tin_type: storedType ?? '',
                                                    tin: '',
                                                })
                                            }
                                        >
                                            Keep the stored number
                                        </Button>
                                    </div>
                                ) : null}
                            </>
                        )}
                        <SwitchField
                            {...field('backup_withholding')}
                            checked={data.backup_withholding}
                            onChange={(checked) => setField('backup_withholding', checked)}
                            description="The IRS has notified the payee that it is subject to backup withholding. Item 2 of the certification is then crossed out on the form."
                        />
                    </CardContent>
                </Card>

                <StickyFormBar
                    summary={data.name || (editing ? `Version ${draft.version}` : 'New draft')}
                    isDirty={form.isDirty}
                    processing={form.processing}
                    submitLabel={editing ? 'Save draft' : 'Create draft'}
                    cancelLabel="Cancel"
                    onCancel={() => router.visit(cancelHref)}
                    idleLabel={editing ? 'Draft loaded' : 'New draft'}
                    idleTone="neutral"
                    processingLabel="Saving…"
                />
            </form>

            <UnsavedChangesDialog guard={navigationGuard} />
        </>
    );
}

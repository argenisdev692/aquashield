/**
 * NewPayeeDialog — who a W-9 is for. Mounted with a key from the page, so each
 * opening starts from an empty form instead of the last attempt.
 *
 * AquaShield is added without a name: it is read from the company data. A
 * vendor or an individual needs one.
 */
import { useState } from 'react';
import { FormAlert, FormDialog, RadioGroupField, TextField } from '@/Components/Forms';
import { useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { PAYEE_KINDS, TAX_DOCUMENTS_PATH } from '@/Modules/TaxDocuments/definitions';
import { newPayee, payeeSchema } from '@/Modules/TaxDocuments/schemas/payee';

const LABELS: Record<string, string> = { kind: 'Kind', display_name: 'Name' };

interface NewPayeeDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** There is one company payee; a second is refused by the server. */
    companyPayeeExists: boolean;
}

export default function NewPayeeDialog({
    open,
    onOpenChange,
    companyPayeeExists,
}: NewPayeeDialogProps) {
    const { form, errors, submit, submitAttempts, touch, setField } = useZodForm({
        initial: newPayee(companyPayeeExists),
        schema: payeeSchema,
    });
    const [submitError, setSubmitError] = useState<string | null>(null);
    const named = form.data.kind !== 'company';

    const onSubmit = (): void => {
        if (form.processing) {
            return;
        }

        setSubmitError(null);
        submit(() => {
            const { onHttpException, onNetworkError } = writeFailureHandlers(
                setSubmitError,
                'The payee could not be added. Try again.',
            );

            // The company's name is never sent: the server reads it from its own record.
            form.transform((data) => ({
                kind: data.kind,
                ...(data.kind === 'company' ? {} : { display_name: data.display_name }),
            }));
            form.post(TAX_DOCUMENTS_PATH, {
                preserveScroll: true,
                preserveState: 'errors',
                onHttpException,
                onNetworkError,
            });
        });
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Add a payee"
            description="A payee is who a W-9 belongs to. Its forms are kept as versions: a correction is a new version, never an edit of a signed one."
            form={{ processing: form.processing, isDirty: form.isDirty, submitAttempts }}
            errors={errors}
            onSubmit={onSubmit}
            submitLabel="Add payee"
            contentClassName="sm:max-w-md"
        >
            <FormAlert message={submitError} />
            <RadioGroupField
                name="kind"
                label={LABELS.kind}
                value={form.data.kind}
                error={errors.kind}
                disabled={form.processing}
                onBlur={() => touch('kind')}
                onChange={(value) => {
                    const next = PAYEE_KINDS.find((kind) => kind.value === value)?.value;

                    if (next !== undefined) {
                        setField('kind', next);
                    }
                }}
                options={PAYEE_KINDS.map((kind) => ({
                    value: kind.value,
                    label: kind.label,
                    description:
                        kind.value === 'company' && companyPayeeExists
                            ? 'Already added.'
                            : kind.description,
                    disabled: kind.value === 'company' && companyPayeeExists,
                }))}
                required
            />
            {named ? (
                <TextField
                    name="display_name"
                    label={LABELS.display_name}
                    value={form.data.display_name}
                    error={errors.display_name}
                    disabled={form.processing}
                    onBlur={() => touch('display_name')}
                    onChange={(value) => setField('display_name', value)}
                    maxLength={255}
                    autocomplete="off"
                    required
                    autoFocus
                    hint="As the payee is known to us. The legal name goes on the form itself."
                />
            ) : (
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    The name is taken from the company data.
                </p>
            )}
        </FormDialog>
    );
}

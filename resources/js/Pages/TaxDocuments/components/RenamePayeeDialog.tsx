/**
 * RenamePayeeDialog — only the name changes; what a payee is and links to is
 * fixed. Mounted with a key from the page so each opening starts from the
 * stored name. The forms keep the legal name they were written with.
 */
import { useState } from 'react';
import { FormAlert, FormDialog, TextField } from '@/Components/Forms';
import { useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { payeeUrl, type Payee } from '@/Modules/TaxDocuments/definitions';
import { renameSchema } from '@/Modules/TaxDocuments/schemas/payee';

interface RenamePayeeDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    payee: Payee;
}

export default function RenamePayeeDialog({ open, onOpenChange, payee }: RenamePayeeDialogProps) {
    const { form, errors, submit, submitAttempts, touch, setField } = useZodForm({
        initial: { display_name: payee.display_name },
        schema: renameSchema,
    });
    const [submitError, setSubmitError] = useState<string | null>(null);

    const onSubmit = (): void => {
        if (form.processing) {
            return;
        }

        setSubmitError(null);
        submit(() => {
            const { onHttpException, onNetworkError } = writeFailureHandlers(
                setSubmitError,
                'The payee could not be renamed. Try again.',
            );

            form.put(payeeUrl(payee.uuid), {
                preserveScroll: true,
                preserveState: 'errors',
                onSuccess: () => onOpenChange(false),
                onHttpException,
                onNetworkError,
            });
        });
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Rename payee"
            description="Forms already written keep the name they were signed with."
            form={{ processing: form.processing, isDirty: form.isDirty, submitAttempts }}
            errors={errors}
            onSubmit={onSubmit}
            submitLabel="Save name"
            submitDisabled={!form.isDirty}
            contentClassName="sm:max-w-md"
        >
            <FormAlert message={submitError} />
            <TextField
                name="display_name"
                label="Name"
                value={form.data.display_name}
                error={errors.display_name}
                disabled={form.processing}
                onBlur={() => touch('display_name')}
                onChange={(value) => setField('display_name', value)}
                maxLength={255}
                autocomplete="off"
                required
                autoFocus
            />
        </FormDialog>
    );
}

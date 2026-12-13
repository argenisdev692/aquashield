/**
 * SignedCopyDialog — files the scan of a form its payee signed on paper.
 *
 * The signature is the payee's, so filing it certifies nothing for the person
 * who files it. It closes the draft: a signed version cannot be edited, and it
 * replaces the one in force. Mounted with a key from the page, so each opening
 * starts empty.
 */
import { X } from 'lucide-react';
import { useState } from 'react';
import {
    DateField,
    FileDropzone,
    FormAlert,
    FormDialog,
    TextField,
    type FormOverlayProps,
} from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { formatBytes } from '@/lib/files';
import { useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { formUrl, type W9Form } from '@/Modules/TaxDocuments/definitions';
import {
    newSignedCopy,
    SCAN_MAX_MB,
    signedCopySchemaFor,
} from '@/Modules/TaxDocuments/schemas/signing';

const LABELS: Record<string, string> = {
    file: 'Scanned form',
    signed_by_name: 'Signed by',
    signed_on: 'Date signed',
    // A draft that changed or closed while the dialog was open.
    status: 'Status',
};

interface SignedCopyDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The copy is filed: the control that opened this is about to be gone. */
    onFiled: () => void;
    finalFocus?: FormOverlayProps['finalFocus'];
    form: W9Form;
    /** The zone the server counts the date signed in. */
    timeZone: string;
}

export default function SignedCopyDialog({
    open,
    onOpenChange,
    onFiled,
    finalFocus,
    form: draft,
    timeZone,
}: SignedCopyDialogProps) {
    const { form, errors, submit, submitAttempts, touch, setField } = useZodForm({
        initial: newSignedCopy(),
        schema: signedCopySchemaFor(timeZone),
    });
    const [submitError, setSubmitError] = useState<string | null>(null);
    const file = form.data.file;

    const onSubmit = (): void => {
        if (form.processing) {
            return;
        }

        setSubmitError(null);
        submit(() => {
            const { onHttpException, onNetworkError } = writeFailureHandlers(
                setSubmitError,
                'The signed copy could not be filed. Try again.',
            );

            form.post(formUrl(draft.uuid, '/signed-copy'), {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    onFiled();
                    onOpenChange(false);
                },
                onHttpException,
                onNetworkError,
            });
        });
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`File the signed copy of version ${draft.version}`}
            description="Use this when the payee signed the form on paper. Filing closes the draft: it can no longer be edited, and it replaces the signed version in force."
            form={{ processing: form.processing, isDirty: form.isDirty, submitAttempts }}
            errors={errors}
            onSubmit={onSubmit}
            submitLabel="File signed copy"
            finalFocus={finalFocus}
            contentClassName="sm:max-w-lg"
        >
            <FormAlert message={submitError} />
            <FileDropzone
                name="file"
                label={LABELS.file}
                files={file === null ? [] : [file]}
                error={errors.file}
                disabled={form.processing}
                required
                accept=".pdf"
                maxSizeMb={SCAN_MAX_MB}
                maxFiles={1}
                onBlur={() => touch('file')}
                onFilesChange={(files) => setField('file', files[0] ?? null)}
                hint="A PDF of the completed, signed form."
            />
            {file === null ? null : (
                <p className="flex flex-wrap items-center gap-2 text-sm text-surface-700 dark:text-surface-200">
                    <span className="min-w-0 wrap-anywhere">
                        {file.name} · {formatBytes(file.size)}
                    </span>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        disabled={form.processing}
                        onClick={() => setField('file', null)}
                    >
                        <X className="size-4" aria-hidden="true" />
                        Remove <span className="sr-only">{file.name}</span>
                    </Button>
                </p>
            )}
            <TextField
                name="signed_by_name"
                label={LABELS.signed_by_name}
                value={form.data.signed_by_name}
                error={errors.signed_by_name}
                disabled={form.processing}
                onBlur={() => touch('signed_by_name')}
                onChange={(value) => setField('signed_by_name', value)}
                maxLength={255}
                autocomplete="off"
                required
                hint="The person who signed the paper."
            />
            <DateField
                name="signed_on"
                label={LABELS.signed_on}
                value={form.data.signed_on === '' ? null : form.data.signed_on}
                error={errors.signed_on}
                disabled={form.processing}
                onBlur={() => touch('signed_on')}
                onChange={(value) => setField('signed_on', value ?? '')}
                required
                hint="The date on the paper. It cannot be in the future."
            />
        </FormDialog>
    );
}

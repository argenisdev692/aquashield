/**
 * Create and edit share one form. A file is sent as multipart: PHP does not read
 * a multipart body on `PUT`, so an update posts with `_method=put`. Without a
 * file an edit only renames. The server stays authoritative for the file's real
 * content (a zip holding the estimate entry).
 */
import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    FileDropzone,
    FormAlert,
    FormErrorSummary,
    StickyFormBar,
    TextField,
    UnsavedChangesDialog,
} from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { formatBytes } from '@/lib/files';
import { useFocusOnRejection, useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { useNavigationGuard } from '@/lib/leave-guard';
import { esxFileUrl, ESX_FILES, type EsxFile } from '../definitions';
import {
    ESX_ACCEPT,
    ESX_FILE_NAME_MAX,
    ESX_MAX_FILE_MB,
    esxFileForm,
    esxFileSchema,
} from '../schemas/esxFile';

const LABELS: Record<string, string> = {
    file_name: 'Name',
    file: 'ESX file',
};

interface EsxFileFormProps {
    file?: EsxFile;
}

export default function EsxFileForm({ file }: EsxFileFormProps) {
    const editing = file !== undefined;
    const { form, errors, submit, submitAttempts, touch, setField } = useZodForm({
        initial: esxFileForm(file),
        schema: esxFileSchema(!editing),
    });
    const [submitError, setSubmitError] = useState<string | null>(null);
    const alertsRef = useRef<HTMLDivElement>(null);

    useUnsavedChangesWarning(form.isDirty);
    const navigationGuard = useNavigationGuard(form.isDirty);
    useFocusOnRejection(form.processing, alertsRef);

    const chosen = form.data.file;
    const cancelHref = editing ? esxFileUrl(file.uuid) : esxFileUrl();
    const percentage = form.progress?.percentage;

    const onSubmit = (event: React.SubmitEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        setSubmitError(null);
        submit(() => {
            // A 422 fills the fields. Anything else keeps the draft and says why.
            const { onHttpException, onNetworkError } = writeFailureHandlers(
                setSubmitError,
                `The ${ESX_FILES.singular} could not be saved. Try again.`,
            );

            form.transform((data) => ({
                ...(editing ? { _method: 'put' } : {}),
                // Blank: the server names an upload after its file and keeps an edit's name.
                ...(data.file_name === '' ? {} : { file_name: data.file_name }),
                ...(data.file === null ? {} : { file: data.file }),
            }));
            form.post(editing ? esxFileUrl(file.uuid) : esxFileUrl(), {
                forceFormData: true,
                preserveScroll: true,
                preserveState: 'errors',
                onHttpException,
                onNetworkError,
            });
        });
    };

    return (
        <>
            <form
                onSubmit={onSubmit}
                className="flex w-full flex-col gap-6"
                noValidate
                inert={form.processing}
            >
                <div ref={alertsRef} className="flex flex-col gap-3 empty:hidden">
                    <FormAlert message={submitError} />
                    <FormErrorSummary
                        errors={errors}
                        labels={LABELS}
                        submitAttempts={submitAttempts}
                    />
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>File</CardTitle>
                        <CardDescription>
                            {editing
                                ? `Current file: ${file.file_name} (${formatBytes(file.file_size)}). Choose a file only to replace it.`
                                : 'The Xactimate estimate. It stays private and is only handed out through a short-lived link.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-3">
                        <FileDropzone
                            name="file"
                            label={LABELS.file}
                            files={chosen === null ? [] : [chosen]}
                            error={errors.file}
                            disabled={form.processing}
                            required={!editing}
                            accept={ESX_ACCEPT}
                            maxSizeMb={ESX_MAX_FILE_MB}
                            maxFiles={1}
                            onBlur={() => touch('file')}
                            onFilesChange={(files) => setField('file', files[0] ?? null)}
                            hint={`An .esx export from Xactimate, ${ESX_MAX_FILE_MB} MB at most.`}
                        />
                        {chosen === null ? null : (
                            <p className="flex flex-wrap items-center gap-2 text-sm text-surface-700 dark:text-surface-200">
                                <span className="min-w-0 wrap-anywhere">
                                    {chosen.name} · {formatBytes(chosen.size)}
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    disabled={form.processing}
                                    onClick={() => setField('file', null)}
                                >
                                    <X className="size-4" aria-hidden="true" />
                                    Remove<span className="sr-only"> {chosen.name}</span>
                                </Button>
                            </p>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Details</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <TextField
                            name="file_name"
                            label={LABELS.file_name}
                            value={form.data.file_name}
                            error={errors.file_name}
                            disabled={form.processing}
                            onBlur={() => touch('file_name')}
                            onChange={(value) => setField('file_name', value)}
                            maxLength={ESX_FILE_NAME_MAX}
                            hint={
                                editing
                                    ? 'The name people see and the name a download is saved under.'
                                    : 'Leave blank to use the name of the file.'
                            }
                            autoFocus={editing}
                        />
                    </CardContent>
                </Card>

                <StickyFormBar
                    summary={form.data.file_name || chosen?.name || `New ${ESX_FILES.singular}`}
                    isDirty={form.isDirty}
                    processing={form.processing}
                    submitLabel={editing ? 'Save changes' : 'Upload file'}
                    cancelLabel="Cancel"
                    onCancel={() => router.visit(cancelHref)}
                    idleLabel={editing ? 'File loaded' : `New ${ESX_FILES.singular}`}
                    idleTone="neutral"
                    processingLabel={
                        chosen === null
                            ? 'Saving…'
                            : percentage === undefined
                              ? 'Uploading and saving…'
                              : `Uploading… ${percentage}%`
                    }
                />
            </form>

            <UnsavedChangesDialog guard={navigationGuard} />
        </>
    );
}

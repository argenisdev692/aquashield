/**
 * Create and edit share one form. A new file is sent as multipart: PHP does not
 * read a multipart body on `PUT`, so an update posts with `_method=put`. Without
 * a file the server keeps the one it holds. The server stays authoritative for
 * the file's real content.
 */
import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    FileDropzone,
    FormAlert,
    FormErrorSummary,
    SelectField,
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
import { templateUrl, type Template, type TemplateDefinition } from '../definitions';
import {
    TEMPLATE_ACCEPT,
    TEMPLATE_MAX_FILE_MB,
    templateForm,
    templateSchema,
} from '../schemas/template';

type Option = Shared.Application.DTOs.SelectOptionData;

const LABELS: Record<string, string> = {
    template_name: 'Name',
    template_type: 'Type',
    template_description: 'Description',
    alliance_company_uuid: 'Alliance company',
    public_adjuster_uuid: 'Public adjuster',
    file: 'File',
};

interface TemplateFormProps {
    definition: TemplateDefinition;
    template?: Template;
    /** The alliance companies or public adjusters a template can be given to. */
    owners: readonly Option[];
}

export default function TemplateForm({ definition, template, owners }: TemplateFormProps) {
    const editing = template !== undefined;
    const owner = definition.owner;
    const { form, errors, submit, submitAttempts, touch, setField } = useZodForm({
        initial: templateForm(definition, template),
        schema: templateSchema(definition, !editing),
    });
    const [submitError, setSubmitError] = useState<string | null>(null);
    const alertsRef = useRef<HTMLDivElement>(null);

    useUnsavedChangesWarning(form.isDirty);
    const navigationGuard = useNavigationGuard(form.isDirty);
    useFocusOnRejection(form.processing, alertsRef);

    // The current owner stays choosable even if it left the list (deleted since).
    const currentOwner = template === undefined || owner === null ? null : owner.of(template);
    const ownerOptions =
        currentOwner === null || owners.some((option) => option.value === currentOwner.value)
            ? [...owners]
            : [currentOwner, ...owners];

    const file = form.data.file;
    const cancelHref = editing ? templateUrl(definition, template.uuid) : templateUrl(definition);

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
                `The ${definition.singular} could not be saved. Try again.`,
            );

            form.transform((data) => ({
                ...(editing ? { _method: 'put' } : {}),
                template_name: data.template_name,
                template_type: data.template_type,
                template_description: data.template_description,
                ...(owner === null ? {} : { [owner.field]: data[owner.field] }),
                ...(data.file === null ? {} : { file: data.file }),
            }));
            form.post(editing ? templateUrl(definition, template.uuid) : templateUrl(definition), {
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
                        <CardTitle>Details</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-5 lg:grid-cols-2">
                        <TextField
                            name="template_name"
                            label={LABELS.template_name}
                            value={form.data.template_name}
                            error={errors.template_name}
                            disabled={form.processing}
                            onBlur={() => touch('template_name')}
                            onChange={(value) => setField('template_name', value)}
                            required
                            maxLength={255}
                            autoFocus={!editing}
                        />
                        <TextField
                            name="template_type"
                            label={LABELS.template_type}
                            value={form.data.template_type}
                            error={errors.template_type}
                            disabled={form.processing}
                            onBlur={() => touch('template_type')}
                            onChange={(value) => setField('template_type', value)}
                            required
                            maxLength={100}
                            hint="Groups templates in the list, for example “Agreement” or “W-9”."
                        />
                        {owner === null ? null : (
                            <SelectField
                                name={owner.field}
                                label={owner.label}
                                value={
                                    form.data[owner.field] === '' ? null : form.data[owner.field]
                                }
                                error={errors[owner.field]}
                                disabled={form.processing}
                                onBlur={() => touch(owner.field)}
                                onChange={(value) => setField(owner.field, value ?? '')}
                                options={ownerOptions}
                                placeholder={`Choose the ${owner.label.toLowerCase()}`}
                                hint="Each one holds a single active document."
                                required
                            />
                        )}
                        <div className={owner === null ? 'lg:col-span-1' : 'lg:col-span-2'}>
                            <TextField
                                name="template_description"
                                label={LABELS.template_description}
                                value={form.data.template_description}
                                error={errors.template_description}
                                disabled={form.processing}
                                onBlur={() => touch('template_description')}
                                onChange={(value) => setField('template_description', value)}
                                maxLength={255}
                            />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>File</CardTitle>
                        <CardDescription>
                            {editing
                                ? `Current file: ${template.file_name}. Choose a file only to replace it.`
                                : 'The document people download or print.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-3">
                        <FileDropzone
                            name="file"
                            label={LABELS.file}
                            files={file === null ? [] : [file]}
                            error={errors.file}
                            disabled={form.processing}
                            required={!editing}
                            accept={TEMPLATE_ACCEPT}
                            maxSizeMb={TEMPLATE_MAX_FILE_MB}
                            maxFiles={1}
                            onBlur={() => touch('file')}
                            onFilesChange={(files) => setField('file', files[0] ?? null)}
                            hint="PDF, DOCX (without macros) or HTML with its images inline. HTML files must not contain scripts or links."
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
                                    Remove<span className="sr-only"> {file.name}</span>
                                </Button>
                            </p>
                        )}
                    </CardContent>
                </Card>

                <StickyFormBar
                    summary={form.data.template_name || `New ${definition.singular}`}
                    isDirty={form.isDirty}
                    processing={form.processing}
                    submitLabel={editing ? 'Save changes' : `Create ${definition.singular}`}
                    cancelLabel="Cancel"
                    onCancel={() => router.visit(cancelHref)}
                    idleLabel={editing ? 'Template loaded' : `New ${definition.singular}`}
                    idleTone="neutral"
                    processingLabel={file === null ? 'Saving…' : 'Uploading and saving…'}
                />
            </form>

            <UnsavedChangesDialog guard={navigationGuard} />
        </>
    );
}

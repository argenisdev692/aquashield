/**
 * Create and edit share one form. The gallery is chosen here only when creating:
 * an existing portfolio edits its gallery in `PortfolioGalleryManager`, which has
 * its own routes. The server stays authoritative.
 */
import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    FormAlert,
    FormErrorSummary,
    ImagesDropzone,
    RadioGroupField,
    SelectField,
    StickyFormBar,
    TextareaField,
    TextField,
    UnsavedChangesDialog,
} from '@/Components/Forms';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { useFocusOnRejection, useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { useNavigationGuard } from '@/lib/leave-guard';
import {
    NO_PROJECT_TYPE,
    PORTFOLIO_MAX_IMAGE_MB,
    PORTFOLIO_MAX_IMAGES,
    portfolioForm,
    portfolioSchema,
    projectTypeValue,
} from '../schemas/portfolio';

const LABELS: Record<string, string> = {
    title: 'Title',
    project_type_uuid: 'Project type',
    status: 'Status',
    description: 'Description',
    images: 'Images',
};

interface PortfolioFormProps {
    projectTypes: Shared.Application.DTOs.SelectOptionData[];
    statuses: Shared.Application.DTOs.SelectOptionData[];
    portfolio?: Modules.Portfolios.Data.PortfolioData;
}

export default function PortfolioForm({ projectTypes, statuses, portfolio }: PortfolioFormProps) {
    const editing = portfolio !== undefined;
    const { form, errors, submit, submitAttempts, touch, setField } = useZodForm({
        initial: portfolioForm(projectTypes, portfolio),
        schema: portfolioSchema,
    });
    const [submitError, setSubmitError] = useState<string | null>(null);
    const alertsRef = useRef<HTMLDivElement>(null);

    useUnsavedChangesWarning(form.isDirty);
    const navigationGuard = useNavigationGuard(form.isDirty);
    useFocusOnRejection(form.processing, alertsRef);

    const typeOptions = [{ value: NO_PROJECT_TYPE, label: 'No project type' }, ...projectTypes];

    /* The server names the failing file (`images.2`); the dropzone shows the first. */
    const imagesError =
        errors.images ?? Object.entries(errors).find(([field]) => field.startsWith('images.'))?.[1];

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
                'The portfolio could not be saved. Try again.',
            );
            const options = {
                preserveScroll: true,
                preserveState: 'errors',
                onHttpException,
                onNetworkError,
            } as const;

            if (portfolio === undefined) {
                form.transform((data) => ({
                    ...data,
                    project_type_uuid: projectTypeValue(data.project_type_uuid),
                }));
                form.post('/portfolios', { ...options, forceFormData: true });

                return;
            }

            // The gallery has its own routes: an update carries the fields only.
            form.transform((data) => ({
                title: data.title,
                description: data.description,
                status: data.status,
                project_type_uuid: projectTypeValue(data.project_type_uuid),
            }));
            form.put(`/portfolios/${portfolio.uuid}`, options);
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
                            name="title"
                            label={LABELS.title}
                            value={form.data.title}
                            error={errors.title}
                            disabled={form.processing}
                            onBlur={() => touch('title')}
                            onChange={(value) => setField('title', value)}
                            required
                            maxLength={255}
                            autoFocus={!editing}
                        />
                        <SelectField
                            name="project_type_uuid"
                            label={LABELS.project_type_uuid}
                            value={form.data.project_type_uuid}
                            error={errors.project_type_uuid}
                            disabled={form.processing}
                            onBlur={() => touch('project_type_uuid')}
                            onChange={(value) =>
                                setField('project_type_uuid', value ?? NO_PROJECT_TYPE)
                            }
                            options={typeOptions}
                            hint="Optional. Groups the portfolio by the kind of job."
                        />
                        <RadioGroupField
                            name="status"
                            label={LABELS.status}
                            value={form.data.status}
                            error={errors.status}
                            disabled={form.processing}
                            onBlur={() => touch('status')}
                            onChange={(value) =>
                                setField('status', value === 'inactive' ? 'inactive' : 'active')
                            }
                            options={statuses}
                            orientation="horizontal"
                            hint="Active portfolios are shown to the public; inactive ones stay drafts."
                            required
                        />
                        <div className="lg:col-span-2">
                            <TextareaField
                                name="description"
                                label={LABELS.description}
                                value={form.data.description}
                                error={errors.description}
                                disabled={form.processing}
                                onBlur={() => touch('description')}
                                onChange={(value) => setField('description', value)}
                                rows={4}
                                maxLength={5000}
                            />
                        </div>
                    </CardContent>
                </Card>

                {editing ? null : (
                    <Card>
                        <CardHeader>
                            <CardTitle>Gallery</CardTitle>
                            <CardDescription>
                                The first image is the cover. Arrange them now, or reorder them
                                later from the edit screen.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <ImagesDropzone
                                name="images"
                                label={LABELS.images}
                                files={form.data.images}
                                error={imagesError}
                                disabled={form.processing}
                                onBlur={() => touch('images')}
                                onFilesChange={(files) => setField('images', files)}
                                maxFiles={PORTFOLIO_MAX_IMAGES}
                                hint={`JPEG, PNG or WebP, up to ${PORTFOLIO_MAX_IMAGE_MB} MB each. At most ${PORTFOLIO_MAX_IMAGES} images.`}
                            />
                        </CardContent>
                    </Card>
                )}

                <StickyFormBar
                    summary={form.data.title || 'New portfolio'}
                    isDirty={form.isDirty}
                    processing={form.processing}
                    submitLabel={editing ? 'Save changes' : 'Create portfolio'}
                    cancelLabel="Cancel"
                    onCancel={() =>
                        router.visit(editing ? `/portfolios/${portfolio.uuid}` : '/portfolios')
                    }
                    idleLabel={editing ? 'Portfolio loaded' : 'New portfolio'}
                    idleTone="neutral"
                    processingLabel={editing ? 'Saving…' : 'Uploading and saving…'}
                />
            </form>

            <UnsavedChangesDialog guard={navigationGuard} />
        </>
    );
}

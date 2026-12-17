import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    FormAlert,
    FormErrorSummary,
    SelectField,
    StickyFormBar,
    TextareaField,
    TextField,
    UnsavedChangesDialog,
} from '@/Components/Forms';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { useFocusOnRejection, useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { useNavigationGuard } from '@/lib/leave-guard';
import { projectTypeForm, projectTypeSchema } from '../schemas/projectType';

const LABELS: Record<string, string> = {
    service_category_uuid: 'Service category',
    title: 'Title',
    description: 'Description',
};

interface ProjectTypeFormProps {
    categories: Shared.Application.DTOs.SelectOptionData[];
    projectType?: Modules.Portfolios.Data.ProjectTypeData;
}

export default function ProjectTypeForm({ categories, projectType }: ProjectTypeFormProps) {
    const editing = projectType !== undefined;
    const { form, errors, submit, submitAttempts, touch, setField } = useZodForm({
        initial: projectTypeForm(categories, projectType),
        schema: projectTypeSchema,
    });
    const [submitError, setSubmitError] = useState<string | null>(null);
    const alertsRef = useRef<HTMLDivElement>(null);

    useUnsavedChangesWarning(form.isDirty);
    const navigationGuard = useNavigationGuard(form.isDirty);
    useFocusOnRejection(form.processing, alertsRef);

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
                'The project type could not be saved. Try again.',
            );
            const options = {
                preserveScroll: true,
                preserveState: 'errors',
                onHttpException,
                onNetworkError,
            } as const;

            if (projectType === undefined) {
                form.post('/project-types', options);

                return;
            }

            form.put(`/project-types/${projectType.uuid}`, options);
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
                            hint="Unique within its service category, ignoring case."
                        />
                        <SelectField
                            name="service_category_uuid"
                            label={LABELS.service_category_uuid}
                            value={form.data.service_category_uuid || null}
                            error={errors.service_category_uuid}
                            disabled={form.processing}
                            onBlur={() => touch('service_category_uuid')}
                            onChange={(value) => setField('service_category_uuid', value ?? '')}
                            options={categories}
                            placeholder="Choose a service category"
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

                <StickyFormBar
                    summary={form.data.title || 'New project type'}
                    isDirty={form.isDirty}
                    processing={form.processing}
                    submitLabel={editing ? 'Save changes' : 'Create project type'}
                    cancelLabel="Cancel"
                    onCancel={() =>
                        router.visit(
                            editing ? `/project-types/${projectType.uuid}` : '/project-types',
                        )
                    }
                    idleLabel={editing ? 'Project type loaded' : 'New project type'}
                    idleTone="neutral"
                    processingLabel={editing ? 'Saving…' : 'Creating…'}
                />
            </form>

            <UnsavedChangesDialog guard={navigationGuard} />
        </>
    );
}

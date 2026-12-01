import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { FormSheet, SelectField, TextareaField, TextField } from '@/Components/Forms';
import { useZodForm } from '@/lib/forms';
import {
    businessGoalOptions,
    funnelStageOptions,
    manualIdeaEmpty,
    manualIdeaSchema,
    platformOptions,
} from '@/Modules/SocialMedia/schemas/socialMedia';

interface ManualIdeaSheetProps {
    open: boolean;
    onClose: () => void;
    /** Keeps the page's leave guard aware of an open, edited drawer. */
    onDirtyChange: (source: string, dirty: boolean) => void;
}

/**
 * "Add manually" is a secondary path, so it lives in a drawer instead of
 * occupying the studio's main column. The drawer owns the form and its dirty
 * guard; the page only learns that it closed.
 */
export default function ManualIdeaSheet({ open, onClose, onDirtyChange }: ManualIdeaSheetProps) {
    const form = useZodForm({ initial: manualIdeaEmpty, schema: manualIdeaSchema });

    useEffect(() => {
        onDirtyChange('manualIdea', open && form.form.isDirty);
    }, [open, form.form.isDirty, onDirtyChange]);

    useEffect(() => () => onDirtyChange('manualIdea', false), [onDirtyChange]);

    const close = (): void => {
        form.form.reset();
        onClose();
    };

    const save = (): void => {
        form.submit(() =>
            form.form.post('/social-media/ideas', {
                preserveScroll: true,
                onSuccess: () => {
                    form.form.reset();
                    onClose();
                    router.reload({ only: ['ideas'] });
                },
            }),
        );
    };

    return (
        <FormSheet
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    close();
                }
            }}
            title="Add an idea manually"
            description="Your own angle is saved next to the AI suggestions and can be generated the same way."
            form={{
                processing: form.form.processing,
                isDirty: form.form.isDirty,
                submitAttempts: form.submitAttempts,
            }}
            errors={form.errors}
            onSubmit={save}
            submitLabel="Save idea"
        >
            <div className="flex flex-col gap-4">
                <TextField
                    label="Idea title"
                    name="title"
                    value={form.form.data.title}
                    onChange={(value) => form.setField('title', value)}
                    onBlur={() => form.touch('title')}
                    error={form.errors.title}
                    placeholder="Why storm season is the best time to inspect a roof"
                    required
                    maxLength={500}
                />

                <div className="grid gap-4 sm:grid-cols-2">
                    <TextField
                        label="Niche (optional)"
                        name="niche"
                        value={form.form.data.niche}
                        onChange={(value) => form.setField('niche', value)}
                        error={form.errors.niche}
                        maxLength={255}
                    />
                    <TextField
                        label="Audience (optional)"
                        name="audience"
                        value={form.form.data.audience}
                        onChange={(value) => form.setField('audience', value)}
                        error={form.errors.audience}
                        maxLength={255}
                    />
                </div>

                <TextareaField
                    label="Angle (optional)"
                    name="angle"
                    value={form.form.data.angle}
                    onChange={(value) => form.setField('angle', value)}
                    error={form.errors.angle}
                    rows={2}
                    maxLength={500}
                />

                <TextareaField
                    label="Hook (optional)"
                    name="hook"
                    value={form.form.data.hook}
                    onChange={(value) => form.setField('hook', value)}
                    error={form.errors.hook}
                    rows={2}
                    maxLength={500}
                />

                <div className="grid gap-4 sm:grid-cols-2">
                    <TextField
                        label="Key trend (optional)"
                        name="key_trend"
                        value={form.form.data.key_trend}
                        onChange={(value) => form.setField('key_trend', value)}
                        error={form.errors.key_trend}
                        maxLength={255}
                    />
                    <SelectField
                        label="Platform (optional)"
                        name="platform"
                        value={form.form.data.platform || null}
                        onChange={(value) => form.setField('platform', value ?? '')}
                        options={platformOptions.map((option) => ({ ...option }))}
                        placeholder="Any platform"
                    />
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <SelectField
                        label="Funnel stage (optional)"
                        name="funnel_stage"
                        value={form.form.data.funnel_stage || null}
                        onChange={(value) => form.setField('funnel_stage', value ?? '')}
                        options={funnelStageOptions.map((option) => ({ ...option }))}
                        placeholder="Any stage"
                    />
                    <SelectField
                        label="Business goal (optional)"
                        name="business_goal"
                        value={form.form.data.business_goal || null}
                        onChange={(value) => form.setField('business_goal', value ?? '')}
                        options={businessGoalOptions.map((option) => ({ ...option }))}
                        placeholder="Any goal"
                    />
                </div>
            </div>
        </FormSheet>
    );
}

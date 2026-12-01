import { FormDialog, TextField, TextareaField, SelectField } from '@/Components/Forms';
import { router } from '@inertiajs/react';
import { useZodForm } from '@/lib/forms';
import {
    businessGoalOptions,
    funnelStageOptions,
    manualIdeaSchema,
    platformOptions,
} from '@/Modules/SocialMedia/schemas/socialMedia';

export type Idea = Modules.SocialMedia.Application.DTOs.SocialMediaIdeaData;

interface IdeaEditDialogProps {
    idea: Idea;
    open: boolean;
    onClose: () => void;
}

export default function IdeaEditDialog({ idea, open, onClose }: IdeaEditDialogProps) {
    const form = useZodForm({
        initial: {
            title: idea.title,
            niche: idea.niche ?? '',
            angle: idea.angle ?? '',
            hook: idea.hook ?? '',
            key_trend: idea.key_trend ?? '',
            audience: idea.audience ?? '',
            platform: idea.platform ?? '',
            funnel_stage: idea.funnel_stage ?? '',
            business_goal: idea.business_goal ?? '',
        },
        schema: manualIdeaSchema,
    });

    const save = (): void => {
        form.submit(() =>
            form.form.put(`/social-media/ideas/${idea.uuid}`, {
                preserveScroll: true,
                onSuccess: () => {
                    onClose();
                    router.reload({ only: ['ideas'] });
                },
            }),
        );
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
            title="Edit idea"
            description="Changes apply to the saved idea. Existing generated content is not modified."
            form={{
                processing: form.form.processing,
                isDirty: form.form.isDirty,
                submitAttempts: form.submitAttempts,
            }}
            errors={form.errors}
            onSubmit={save}
            submitLabel="Save idea"
        >
            <div className="flex flex-col gap-3">
                <TextField
                    label="Idea title"
                    name="title"
                    value={form.form.data.title}
                    onChange={(value) => form.setField('title', value)}
                    onBlur={() => form.touch('title')}
                    error={form.errors.title}
                    required
                    maxLength={500}
                />

                <div className="grid gap-3 sm:grid-cols-2">
                    <TextField
                        label="Niche"
                        name="niche"
                        value={form.form.data.niche}
                        onChange={(value) => form.setField('niche', value)}
                        error={form.errors.niche}
                        maxLength={255}
                    />
                    <TextField
                        label="Audience"
                        name="audience"
                        value={form.form.data.audience}
                        onChange={(value) => form.setField('audience', value)}
                        error={form.errors.audience}
                        maxLength={255}
                    />
                </div>

                <TextareaField
                    label="Angle"
                    name="angle"
                    value={form.form.data.angle}
                    onChange={(value) => form.setField('angle', value)}
                    error={form.errors.angle}
                    rows={2}
                    maxLength={500}
                />

                <TextareaField
                    label="Hook"
                    name="hook"
                    value={form.form.data.hook}
                    onChange={(value) => form.setField('hook', value)}
                    error={form.errors.hook}
                    rows={2}
                    maxLength={500}
                />

                <div className="grid gap-3 sm:grid-cols-2">
                    <TextField
                        label="Key trend"
                        name="key_trend"
                        value={form.form.data.key_trend}
                        onChange={(value) => form.setField('key_trend', value)}
                        error={form.errors.key_trend}
                        maxLength={255}
                    />
                    <SelectField
                        label="Platform"
                        name="platform"
                        value={form.form.data.platform || null}
                        onChange={(value) => form.setField('platform', value ?? '')}
                        options={platformOptions.map((option) => ({ ...option }))}
                        placeholder="Any platform"
                    />
                </div>

                <div className="grid gap-3 sm:grid-cols-2">
                    <SelectField
                        label="Funnel stage"
                        name="funnel_stage"
                        value={form.form.data.funnel_stage || null}
                        onChange={(value) => form.setField('funnel_stage', value ?? '')}
                        options={funnelStageOptions.map((option) => ({ ...option }))}
                        placeholder="Any stage"
                    />
                    <SelectField
                        label="Business goal"
                        name="business_goal"
                        value={form.form.data.business_goal || null}
                        onChange={(value) => form.setField('business_goal', value ?? '')}
                        options={businessGoalOptions.map((option) => ({ ...option }))}
                        placeholder="Any goal"
                    />
                </div>
            </div>
        </FormDialog>
    );
}

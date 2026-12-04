import { Plus } from 'lucide-react';
import { useEffect, useEffectEvent } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { FormErrorSummary, NumberField, TextareaField } from '@/Components/Forms';
import { useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { campaignSceneSchema } from '@/Modules/Campaigns/schemas/campaignScene';

type NewSceneFormProps = {
    campaignUuid: string;
    canEdit: boolean;
    onDirtyChange?: (dirty: boolean) => void;
};

export default function NewSceneForm({ campaignUuid, canEdit, onDirtyChange }: NewSceneFormProps) {
    const form = useZodForm({
        initial: {
            duration: 5,
            voiceover: '',
            visual_description: '',
            image_prompt: '',
            video_prompt: '',
            on_screen_text: '',
            transition: 'cut',
        },
        schema: campaignSceneSchema,
    });
    useUnsavedChangesWarning(form.form.isDirty);

    const reportDirty = useEffectEvent((dirty: boolean) => onDirtyChange?.(dirty));

    useEffect(() => {
        reportDirty(form.form.isDirty);

        return () => reportDirty(false);
    }, [form.form.isDirty]);

    if (!canEdit) {
        return null;
    }

    const submit = (): void => {
        form.submit(() =>
            form.form.post(`/campaigns/${campaignUuid}/scenes`, {
                preserveScroll: true,
                onSuccess: () => form.form.resetAndClearErrors(),
            }),
        );
    };

    return (
        <Card className="border-dashed">
            <CardHeader>
                <CardTitle as="h3" className="text-base">
                    Add a scene
                </CardTitle>
            </CardHeader>
            <CardContent>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        submit();
                    }}
                    className="grid gap-3"
                >
                    <FormErrorSummary errors={form.errors} submitAttempts={form.submitAttempts} />
                    <NumberField
                        label="Duration (seconds)"
                        name="new-scene-duration"
                        value={form.form.data.duration}
                        onChange={(value) => form.setField('duration', value ?? 0)}
                        onBlur={() => form.touch('duration')}
                        error={form.errors.duration}
                        min={1}
                        max={30}
                        step={1}
                        required
                    />
                    <TextareaField
                        label="Voiceover"
                        name="new-scene-voiceover"
                        value={form.form.data.voiceover}
                        onChange={(value) => form.setField('voiceover', value)}
                        onBlur={() => form.touch('voiceover')}
                        error={form.errors.voiceover}
                        rows={2}
                        maxLength={2000}
                        required
                    />
                    <TextareaField
                        label="Visual description"
                        name="new-scene-visual"
                        value={form.form.data.visual_description}
                        onChange={(value) => form.setField('visual_description', value)}
                        onBlur={() => form.touch('visual_description')}
                        error={form.errors.visual_description}
                        rows={2}
                        maxLength={2000}
                        required
                    />
                    <TextareaField
                        label="Image prompt"
                        name="new-scene-image"
                        value={form.form.data.image_prompt}
                        onChange={(value) => form.setField('image_prompt', value)}
                        onBlur={() => form.touch('image_prompt')}
                        error={form.errors.image_prompt}
                        rows={2}
                        maxLength={2000}
                        required
                    />
                    <TextareaField
                        label="Video prompt"
                        name="new-scene-video"
                        value={form.form.data.video_prompt}
                        onChange={(value) => form.setField('video_prompt', value)}
                        onBlur={() => form.touch('video_prompt')}
                        error={form.errors.video_prompt}
                        rows={2}
                        maxLength={2000}
                        required
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        size="sm"
                        disabled={form.form.processing}
                    >
                        <Plus aria-hidden="true" className="size-3.5" />
                        Add scene
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}

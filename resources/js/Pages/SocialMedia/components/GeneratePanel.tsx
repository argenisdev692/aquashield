import { Link } from '@inertiajs/react';
import { Sparkles, Wand2 } from 'lucide-react';
import { useEffect, type Ref } from 'react';
import { CheckboxField, FormErrorSummary, SelectField, TextField } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import { useZodForm } from '@/lib/forms';
import { HttpRequestError } from '@/lib/http';
import type { SocialMediaStudioController } from '@/Modules/SocialMedia/hooks/useSocialMediaStudio';
import {
    brandVoiceOptions,
    businessGoalOptions,
    funnelStageOptions,
    generateSchema,
    imageModeOptions,
    languageOptions,
    providerOptions,
    type GenerateForm,
} from '@/Modules/SocialMedia/schemas/socialMedia';
import type { Idea } from './IdeaEditDialog';

interface GeneratePanelProps {
    idea: Idea;
    studio: SocialMediaStudioController;
    isGenerationForThisIdea: boolean;
    onDirtyChange: (source: string, dirty: boolean) => void;
    onGenerationStarted: (idea: Idea) => void;
    onDismissGeneration: () => void;
    /** Lets the page bring the brief into view after a bank selection. */
    containerRef?: Ref<HTMLDivElement>;
}

export default function GeneratePanel({
    idea,
    studio,
    isGenerationForThisIdea,
    onDirtyChange,
    onGenerationStarted,
    onDismissGeneration,
    containerRef,
}: GeneratePanelProps) {
    const initial: GenerateForm = {
        topic: idea.title,
        provider: 'openai',
        language: 'en',
        business_goal: idea.business_goal ?? 'awareness',
        brand_voice: 'professional',
        funnel_stage: idea.funnel_stage ?? 'tofu',
        angle: idea.angle ?? '',
        hook: idea.hook ?? '',
        key_trend: idea.key_trend ?? '',
        niche: idea.niche ?? '',
        audience: idea.audience ?? '',
        image_mode: 'none',
        generate_voiceover: false,
    };
    const form = useZodForm({ initial, schema: generateSchema });
    const generation = isGenerationForThisIdea ? studio.generation.data : undefined;
    const generationError =
        isGenerationForThisIdea && studio.generation.error !== null
            ? studio.generation.error instanceof HttpRequestError
                ? studio.generation.error.message
                : 'The generation status could not be refreshed. Check your connection and retry.'
            : null;
    const isGeneratingAnother = studio.isGenerating && !isGenerationForThisIdea;
    const startError =
        studio.start.error !== null && studio.start.variables?.topic === idea.title
            ? studio.start.error
            : null;

    const isDirty = form.form.isDirty;

    useEffect(() => {
        onDirtyChange('generate', isDirty);
    }, [isDirty, onDirtyChange]);

    useEffect(() => () => onDirtyChange('generate', false), [onDirtyChange]);

    const applyStartFieldErrors = (error: Error): void => {
        if (!(error instanceof HttpRequestError)) {
            return;
        }

        for (const [field, message] of Object.entries(error.fieldErrors)) {
            if (Object.hasOwn(form.form.data, field)) {
                form.form.setError(field as keyof GenerateForm, message);
            }
        }
    };

    const submit = (): void => {
        studio.start.reset();
        form.submit(() =>
            studio.start.mutate(form.form.data, {
                onSuccess: () => onGenerationStarted(idea),
                onError: applyStartFieldErrors,
            }),
        );
    };

    return (
        <Card ref={containerRef} className="[--card-spacing:--spacing(6)]">
            <CardHeader>
                <CardTitle role="heading" aria-level={2} className="flex items-center gap-2">
                    <Wand2 className="size-4 text-aq-accent" aria-hidden="true" />
                    Generate content
                </CardTitle>
                <CardDescription>
                    One package covers LinkedIn, X, Instagram, Facebook and TikTok. The quality loop
                    runs in the background.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        submit();
                    }}
                    className="flex flex-col gap-4"
                >
                    <FormErrorSummary errors={form.errors} submitAttempts={form.submitAttempts} />

                    {startError !== null ? (
                        <p
                            role="alert"
                            className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                        >
                            {startError.message}
                        </p>
                    ) : null}

                    {generationError !== null ? (
                        <div
                            role="alert"
                            className="flex flex-wrap items-center gap-2 rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                        >
                            <span>{generationError}</span>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => void studio.generation.refetch()}
                            >
                                Retry
                            </Button>
                        </div>
                    ) : null}

                    <TextField
                        label="Topic"
                        name="topic"
                        value={form.form.data.topic}
                        onChange={(value) => form.setField('topic', value)}
                        onBlur={() => form.touch('topic')}
                        error={form.errors.topic}
                        required
                        maxLength={255}
                    />

                    <div className="grid gap-4 sm:grid-cols-2">
                        <SelectField
                            label="Provider"
                            name="provider"
                            value={form.form.data.provider}
                            onChange={(value) => form.setField('provider', value ?? 'openai')}
                            options={providerOptions.map((option) => ({ ...option }))}
                            required
                        />
                        <SelectField
                            label="Language"
                            name="language"
                            value={form.form.data.language}
                            onChange={(value) => form.setField('language', value ?? 'en')}
                            options={languageOptions.map((option) => ({ ...option }))}
                            required
                        />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <SelectField
                            label="Brand voice"
                            name="brand_voice"
                            value={form.form.data.brand_voice}
                            onChange={(value) =>
                                form.setField('brand_voice', value ?? 'professional')
                            }
                            options={brandVoiceOptions.map((option) => ({ ...option }))}
                            required
                        />
                        <SelectField
                            label="Funnel stage"
                            name="funnel_stage"
                            value={form.form.data.funnel_stage}
                            onChange={(value) => form.setField('funnel_stage', value ?? 'tofu')}
                            options={funnelStageOptions.map((option) => ({ ...option }))}
                            required
                        />
                    </div>

                    <SelectField
                        label="Business goal"
                        name="business_goal"
                        value={form.form.data.business_goal}
                        onChange={(value) => form.setField('business_goal', value ?? 'awareness')}
                        options={businessGoalOptions.map((option) => ({ ...option }))}
                        required
                    />

                    <SelectField
                        label="Image mode"
                        name="image_mode"
                        value={form.form.data.image_mode}
                        onChange={(value) =>
                            form.setField(
                                'image_mode',
                                (value ?? 'none') as GenerateForm['image_mode'],
                            )
                        }
                        options={imageModeOptions.map((option) => ({ ...option }))}
                        hint="Full renders six images; none bills no image call."
                        required
                    />

                    <CheckboxField
                        label="Generate voiceover (TikTok / Instagram)"
                        name="generate_voiceover"
                        checked={form.form.data.generate_voiceover}
                        onChange={(checked) => form.setField('generate_voiceover', checked)}
                        hint="Skipped automatically if the speech provider is not configured."
                    />

                    <Button
                        type="submit"
                        disabled={studio.isGenerating}
                        className="w-full"
                        title={
                            isGeneratingAnother
                                ? 'Wait for the other generation to finish.'
                                : undefined
                        }
                    >
                        <Sparkles className="size-4" aria-hidden="true" />
                        {studio.isGenerating
                            ? isGeneratingAnother
                                ? 'Another generation is running'
                                : 'Generating…'
                            : 'Generate package'}
                    </Button>
                </form>

                {isGenerationForThisIdea && generation !== undefined ? (
                    <div
                        role="status"
                        aria-live="polite"
                        className="mt-4 rounded-lg border border-aq-content-line bg-surface-50 p-3 dark:bg-surface-900"
                    >
                        <p className="flex flex-wrap items-center gap-2 text-sm">
                            <Tag
                                variant={
                                    generation.status === 'ready'
                                        ? 'success'
                                        : generation.status === 'needs_review'
                                          ? 'warning'
                                          : 'default'
                                }
                            >
                                {generation.status.replaceAll('_', ' ')}
                            </Tag>
                            {generation.status === 'generating'
                                ? 'The quality loop is running. This page will update automatically.'
                                : generation.status === 'ready'
                                  ? 'All quality scores passed. Review and publish when ready.'
                                  : 'The best attempt needs review before publishing.'}
                        </p>
                        {generation.quality_warning_message !== null ? (
                            <p className="mt-2 text-xs text-aq-warning">
                                {generation.quality_warning_message}
                            </p>
                        ) : null}
                        {generation.status !== 'generating' ? (
                            <div className="mt-3 flex flex-wrap gap-2">
                                <Button
                                    render={<Link href={`/social-media/${generation.uuid}/edit`} />}
                                    nativeButton={false}
                                    size="sm"
                                    variant="outline"
                                >
                                    Review package
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={onDismissGeneration}
                                >
                                    Dismiss
                                </Button>
                            </div>
                        ) : null}
                    </div>
                ) : null}
            </CardContent>
        </Card>
    );
}

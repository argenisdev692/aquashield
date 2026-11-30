import { Head, Link, router, usePage } from '@inertiajs/react';
import { Lightbulb, Pencil, Plus, Sparkles, Trash2, Wand2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import {
    CheckboxField,
    FormErrorSummary,
    SelectField,
    TextareaField,
    TextField,
} from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { useZodForm } from '@/lib/forms';
import { useSocialMediaStudio } from '@/Modules/SocialMedia/hooks/useSocialMediaStudio';
import {
    aiTopicsInitial,
    aiTopicsSchema,
    brandVoiceOptions,
    businessGoalOptions,
    funnelStageOptions,
    generateSchema,
    imageModeOptions,
    languageOptions,
    manualIdeaEmpty,
    manualIdeaSchema,
    platformOptions,
    providerOptions,
    type GenerateForm,
} from '@/Modules/SocialMedia/schemas/socialMedia';

type Idea = Modules.SocialMedia.Application.DTOs.SocialMediaIdeaData;

type CreateProps = {
    ideas: Idea[];
    canCreateIdea: boolean;
    canUpdateIdea: boolean;
    canDeleteIdea: boolean;
};

function IdeaEditDialog({
    idea,
    open,
    onClose,
}: {
    idea: Idea;
    open: boolean;
    onClose: () => void;
}) {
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
        <CrudDialog
            open={open}
            onOpenChange={(next) => {
                if (!next && !form.form.processing) {
                    onClose();
                }
            }}
            title="Edit idea"
            description="Changes apply to the saved idea. Existing generated content is not modified."
            confirmLabel="Save idea"
            onConfirm={save}
            loading={form.form.processing}
            error={Object.values(form.errors)[0] ?? null}
        >
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    save();
                }}
                className="flex flex-col gap-3"
            >
                <FormErrorSummary errors={form.errors} submitAttempts={form.submitAttempts} />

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
            </form>
        </CrudDialog>
    );
}

function IdeaBank({
    ideas,
    canCreate,
    canUpdate,
    canDelete,
    selectedUuid,
    onSelect,
}: {
    ideas: Idea[];
    canCreate: boolean;
    canUpdate: boolean;
    canDelete: boolean;
    selectedUuid: string | null;
    onSelect: (idea: Idea) => void;
}) {
    const studio = useSocialMediaStudio();
    const aiForm = useZodForm({ initial: aiTopicsInitial, schema: aiTopicsSchema });
    const manualForm = useZodForm({ initial: manualIdeaEmpty, schema: manualIdeaSchema });
    const [pendingDelete, setPendingDelete] = useState<Idea | null>(null);
    const [pendingEdit, setPendingEdit] = useState<Idea | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);

    const suggest = (): void => {
        aiForm.submit(() =>
            studio.suggest.mutate(aiForm.form.data, {
                onSuccess: () => router.reload({ only: ['ideas'] }),
            }),
        );
    };

    const saveManual = (): void => {
        manualForm.submit(() =>
            manualForm.form.post('/social-media/ideas', {
                preserveScroll: true,
                onSuccess: () => {
                    manualForm.form.reset();
                    router.reload({ only: ['ideas'] });
                },
            }),
        );
    };

    const confirmDelete = (): void => {
        if (pendingDelete === null || deleting) {
            return;
        }

        setDeleting(true);
        setDeleteError(null);

        router.delete(`/social-media/ideas/${pendingDelete.uuid}`, {
            preserveScroll: true,
            onError: (errors: Record<string, string>) =>
                setDeleteError(Object.values(errors)[0] ?? 'The idea could not be deleted.'),
            onSuccess: () => {
                setPendingDelete(null);
                router.reload({ only: ['ideas'] });
            },
            onFinish: () => setDeleting(false),
        });
    };

    return (
        <div className="flex flex-col gap-4">
            {canCreate ? (
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Sparkles className="size-4 text-aq-accent" aria-hidden="true" />
                            Generate 10 ideas
                        </CardTitle>
                        <CardDescription>
                            Grounded in the company profile and current research. Each batch is
                            saved to your idea bank.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                suggest();
                            }}
                            className="flex flex-col gap-3"
                        >
                            <FormErrorSummary
                                errors={aiForm.errors}
                                submitAttempts={aiForm.submitAttempts}
                            />

                            {studio.suggest.error !== null ? (
                                <p
                                    role="alert"
                                    className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                                >
                                    {studio.suggest.error.message}
                                </p>
                            ) : null}

                            <div className="grid gap-3 sm:grid-cols-2">
                                <SelectField
                                    label="Provider"
                                    name="provider"
                                    value={aiForm.form.data.provider}
                                    onChange={(value) =>
                                        aiForm.setField('provider', value ?? 'openai')
                                    }
                                    options={providerOptions.map((option) => ({ ...option }))}
                                    required
                                />
                                <SelectField
                                    label="Language"
                                    name="language"
                                    value={aiForm.form.data.language}
                                    onChange={(value) => aiForm.setField('language', value ?? 'en')}
                                    options={languageOptions.map((option) => ({ ...option }))}
                                    required
                                />
                            </div>

                            <TextField
                                label="Niche (optional)"
                                name="niche"
                                value={aiForm.form.data.niche}
                                onChange={(value) => aiForm.setField('niche', value)}
                                onBlur={() => aiForm.touch('niche')}
                                error={aiForm.errors.niche}
                                placeholder="Roofing, water mitigation, mold remediation…"
                                maxLength={255}
                            />

                            <TextField
                                label="Audience (optional)"
                                name="audience"
                                value={aiForm.form.data.audience}
                                onChange={(value) => aiForm.setField('audience', value)}
                                onBlur={() => aiForm.touch('audience')}
                                error={aiForm.errors.audience}
                                placeholder="Homeowners in Houston"
                                maxLength={255}
                            />

                            <SelectField
                                label="Business goal"
                                name="business_goal"
                                value={aiForm.form.data.business_goal}
                                onChange={(value) =>
                                    aiForm.setField('business_goal', value ?? 'awareness')
                                }
                                options={businessGoalOptions.map((option) => ({ ...option }))}
                                required
                            />

                            <Button type="submit" disabled={studio.suggest.isPending}>
                                <Wand2 className="size-4" aria-hidden="true" />
                                {studio.suggest.isPending ? 'Researching…' : 'Generate ideas'}
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            ) : null}

            {canCreate ? (
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Plus className="size-4 text-aq-accent" aria-hidden="true" />
                            Add an idea manually
                        </CardTitle>
                        <CardDescription>
                            Your own angle is saved next to the AI suggestions and can be generated
                            the same way.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                saveManual();
                            }}
                            className="flex flex-col gap-3"
                        >
                            <FormErrorSummary
                                errors={manualForm.errors}
                                submitAttempts={manualForm.submitAttempts}
                            />

                            <TextField
                                label="Idea title"
                                name="title"
                                value={manualForm.form.data.title}
                                onChange={(value) => manualForm.setField('title', value)}
                                onBlur={() => manualForm.touch('title')}
                                error={manualForm.errors.title}
                                placeholder="Why storm season is the best time to inspect a roof"
                                required
                                maxLength={500}
                            />

                            <div className="grid gap-3 sm:grid-cols-2">
                                <TextField
                                    label="Niche (optional)"
                                    name="niche"
                                    value={manualForm.form.data.niche}
                                    onChange={(value) => manualForm.setField('niche', value)}
                                    error={manualForm.errors.niche}
                                    maxLength={255}
                                />
                                <TextField
                                    label="Audience (optional)"
                                    name="audience"
                                    value={manualForm.form.data.audience}
                                    onChange={(value) => manualForm.setField('audience', value)}
                                    error={manualForm.errors.audience}
                                    maxLength={255}
                                />
                            </div>

                            <TextareaField
                                label="Angle (optional)"
                                name="angle"
                                value={manualForm.form.data.angle}
                                onChange={(value) => manualForm.setField('angle', value)}
                                error={manualForm.errors.angle}
                                rows={2}
                                maxLength={500}
                            />

                            <TextareaField
                                label="Hook (optional)"
                                name="hook"
                                value={manualForm.form.data.hook}
                                onChange={(value) => manualForm.setField('hook', value)}
                                error={manualForm.errors.hook}
                                rows={2}
                                maxLength={500}
                            />

                            <div className="grid gap-3 sm:grid-cols-2">
                                <TextField
                                    label="Key trend (optional)"
                                    name="key_trend"
                                    value={manualForm.form.data.key_trend}
                                    onChange={(value) => manualForm.setField('key_trend', value)}
                                    error={manualForm.errors.key_trend}
                                    maxLength={255}
                                />
                                <SelectField
                                    label="Platform (optional)"
                                    name="platform"
                                    value={manualForm.form.data.platform || null}
                                    onChange={(value) =>
                                        manualForm.setField('platform', value ?? '')
                                    }
                                    options={platformOptions.map((option) => ({ ...option }))}
                                    placeholder="Any platform"
                                />
                            </div>

                            <div className="grid gap-3 sm:grid-cols-2">
                                <SelectField
                                    label="Funnel stage (optional)"
                                    name="funnel_stage"
                                    value={manualForm.form.data.funnel_stage || null}
                                    onChange={(value) =>
                                        manualForm.setField('funnel_stage', value ?? '')
                                    }
                                    options={funnelStageOptions.map((option) => ({ ...option }))}
                                    placeholder="Any stage"
                                />
                                <SelectField
                                    label="Business goal (optional)"
                                    name="business_goal"
                                    value={manualForm.form.data.business_goal || null}
                                    onChange={(value) =>
                                        manualForm.setField('business_goal', value ?? '')
                                    }
                                    options={businessGoalOptions.map((option) => ({ ...option }))}
                                    placeholder="Any goal"
                                />
                            </div>

                            <Button type="submit" disabled={manualForm.form.processing}>
                                <Plus className="size-4" aria-hidden="true" />
                                Save idea
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            ) : null}

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <Lightbulb className="size-4 text-aq-accent" aria-hidden="true" />
                        Your idea bank
                    </CardTitle>
                    <CardDescription>
                        Pick an idea to generate a full five-platform package.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {ideas.length === 0 ? (
                        <p className="py-6 text-center text-sm text-surface-600 dark:text-surface-300">
                            No ideas yet. Generate a batch or add one manually.
                        </p>
                    ) : (
                        <ul className="flex flex-col gap-2">
                            {ideas.map((idea) => (
                                <li
                                    key={idea.uuid}
                                    className="flex items-start justify-between gap-3 rounded-lg border border-aq-content-line bg-surface-50 px-3 py-3 dark:bg-surface-900"
                                >
                                    <button
                                        type="button"
                                        onClick={() => onSelect(idea)}
                                        className="flex min-w-0 flex-1 flex-col gap-1 text-left"
                                    >
                                        <span className="flex flex-wrap items-center gap-2">
                                            <Tag
                                                variant={
                                                    idea.source === 'ai' ? 'default' : 'outline'
                                                }
                                                className="shrink-0 px-1.5 py-0 text-[10px]"
                                            >
                                                {idea.source === 'ai' ? 'AI' : 'Manual'}
                                            </Tag>
                                            {idea.platform !== null ? (
                                                <span className="text-xs text-surface-500 dark:text-surface-400">
                                                    {idea.platform}
                                                </span>
                                            ) : null}
                                            {idea.funnel_stage !== null ? (
                                                <span className="text-xs text-surface-500 dark:text-surface-400">
                                                    {idea.funnel_stage.toUpperCase()}
                                                </span>
                                            ) : null}
                                        </span>
                                        <span className="font-medium text-surface-900 dark:text-surface-0">
                                            {idea.title}
                                        </span>
                                        {idea.angle !== null && idea.angle !== '' ? (
                                            <span className="line-clamp-2 text-xs text-surface-600 dark:text-surface-300">
                                                {idea.angle}
                                            </span>
                                        ) : null}
                                    </button>

                                    <div className="flex shrink-0 items-center gap-1">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant={
                                                selectedUuid === idea.uuid ? 'default' : 'outline'
                                            }
                                            onClick={() => onSelect(idea)}
                                        >
                                            Use
                                        </Button>
                                        {canUpdate ? (
                                            <Button
                                                type="button"
                                                size="icon-sm"
                                                variant="ghost"
                                                aria-label={`Edit ${idea.title}`}
                                                onClick={() => setPendingEdit(idea)}
                                            >
                                                <Pencil className="size-3.5" aria-hidden="true" />
                                            </Button>
                                        ) : null}
                                        {canDelete ? (
                                            <Button
                                                type="button"
                                                size="icon-sm"
                                                variant="ghost"
                                                aria-label={`Delete ${idea.title}`}
                                                onClick={() => {
                                                    setDeleteError(null);
                                                    setPendingDelete(idea);
                                                }}
                                            >
                                                <Trash2 className="size-3.5" aria-hidden="true" />
                                            </Button>
                                        ) : null}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>

            {pendingEdit !== null ? (
                <IdeaEditDialog
                    idea={pendingEdit}
                    open={pendingEdit !== null}
                    onClose={() => setPendingEdit(null)}
                />
            ) : null}

            <CrudDialog
                open={pendingDelete !== null}
                onOpenChange={(open) => {
                    if (!open && !deleting) {
                        setPendingDelete(null);
                        setDeleteError(null);
                    }
                }}
                title={`Delete “${pendingDelete?.title ?? 'this idea'}”?`}
                description="The idea leaves your bank. Generated content is not affected."
                confirmLabel="Delete"
                confirmVariant="destructive"
                onConfirm={confirmDelete}
                loading={deleting}
                error={deleteError}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    This action cannot be undone.
                </p>
            </CrudDialog>
        </div>
    );
}

function GeneratePanel({ idea }: { idea: Idea }) {
    const studio = useSocialMediaStudio();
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
    const generation = studio.generation.data;

    const submit = (): void => {
        form.submit(() => studio.start.mutate(form.form.data));
    };

    return (
        <Card className="h-fit">
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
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
                    className="flex flex-col gap-3"
                >
                    <FormErrorSummary errors={form.errors} submitAttempts={form.submitAttempts} />

                    {studio.start.error !== null ? (
                        <p
                            role="alert"
                            className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                        >
                            {studio.start.error.message}
                        </p>
                    ) : null}

                    <TextField
                        label="Topic"
                        name="topic"
                        value={form.form.data.topic}
                        onChange={(value) => form.setField('topic', value)}
                        onBlur={() => form.touch('topic')}
                        error={form.errors.topic}
                        required
                        maxLength={500}
                    />

                    <div className="grid gap-3 sm:grid-cols-2">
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

                    <div className="grid gap-3 sm:grid-cols-2">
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

                    <Button type="submit" disabled={studio.isGenerating}>
                        <Sparkles className="size-4" aria-hidden="true" />
                        {studio.isGenerating ? 'Generating…' : 'Generate package'}
                    </Button>
                </form>

                {generation !== undefined ? (
                    <div className="mt-4 rounded-lg border border-aq-content-line bg-surface-50 p-3 dark:bg-surface-900">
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
                            <Button
                                render={<Link href={`/social-media/${generation.uuid}/edit`} />}
                                nativeButton={false}
                                size="sm"
                                variant="outline"
                                className="mt-3"
                            >
                                Review package
                            </Button>
                        ) : null}
                    </div>
                ) : null}
            </CardContent>
        </Card>
    );
}

export default function SocialMediaCreate() {
    const page = usePage<CreateProps>();
    const { ideas, canCreateIdea, canUpdateIdea, canDeleteIdea } = page.props;
    const [selected, setSelected] = useState<Idea | null>(ideas[0] ?? null);

    useEffect(() => {
        if (selected === null || !ideas.some((idea) => idea.uuid === selected.uuid)) {
            setSelected(ideas[0] ?? null);
        }
    }, [ideas, selected]);

    return (
        <AppLayout
            title="New social media content"
            subtitle="Pick a niche idea or add your own, then let the quality loop build the five-platform package."
            actions={
                <Button
                    render={<Link href="/social-media" />}
                    nativeButton={false}
                    variant="outline"
                    size="header"
                >
                    Back to list
                </Button>
            }
        >
            <Head title="New social media content" />

            <div className="grid gap-6 xl:grid-cols-[minmax(0,1.1fr)_minmax(0,0.9fr)]">
                <IdeaBank
                    ideas={ideas}
                    canCreate={canCreateIdea}
                    canUpdate={canUpdateIdea}
                    canDelete={canDeleteIdea}
                    selectedUuid={selected?.uuid ?? null}
                    onSelect={setSelected}
                />

                {selected !== null ? (
                    <GeneratePanel key={selected.uuid} idea={selected} />
                ) : (
                    <Card className="h-fit">
                        <CardHeader>
                            <CardTitle>Pick an idea</CardTitle>
                            <CardDescription>
                                Generate a batch of AI ideas or add one manually. Selecting an idea
                                fills the generation form.
                            </CardDescription>
                        </CardHeader>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}

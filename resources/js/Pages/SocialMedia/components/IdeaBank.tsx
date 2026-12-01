import { router } from '@inertiajs/react';
import { Lightbulb, Pencil, Plus, Sparkles, Trash2, Wand2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { FormErrorSummary, SelectField, TextField, TextareaField } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import { HttpRequestError } from '@/lib/http';
import { httpErrorCopy, NETWORK_ERROR_COPY } from '@/lib/inertia-errors';
import { useZodForm } from '@/lib/forms';
import type { SocialMediaStudioController } from '@/Modules/SocialMedia/hooks/useSocialMediaStudio';
import {
    aiTopicsInitial,
    aiTopicsSchema,
    businessGoalOptions,
    funnelStageOptions,
    languageOptions,
    manualIdeaEmpty,
    manualIdeaSchema,
    platformOptions,
    providerOptions,
} from '@/Modules/SocialMedia/schemas/socialMedia';
import IdeaEditDialog, { type Idea } from './IdeaEditDialog';

interface IdeaBankProps {
    ideas: Idea[];
    canCreate: boolean;
    canUpdate: boolean;
    canDelete: boolean;
    selectedUuid: string | null;
    studio: SocialMediaStudioController;
    onSelect: (idea: Idea) => void;
    onDirtyChange: (source: string, dirty: boolean) => void;
}

const platformLabel = (platform: string | null): string =>
    platform === null
        ? ''
        : (platformOptions.find((option) => option.value === platform)?.label ?? platform);

export default function IdeaBank({
    ideas,
    canCreate,
    canUpdate,
    canDelete,
    selectedUuid,
    studio,
    onSelect,
    onDirtyChange,
}: IdeaBankProps) {
    const aiForm = useZodForm({ initial: aiTopicsInitial, schema: aiTopicsSchema });
    const manualForm = useZodForm({ initial: manualIdeaEmpty, schema: manualIdeaSchema });
    const [pendingDelete, setPendingDelete] = useState<Idea | null>(null);
    const [pendingEdit, setPendingEdit] = useState<Idea | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);

    const isDirty = aiForm.form.isDirty || manualForm.form.isDirty;

    useEffect(() => {
        onDirtyChange('ideas', isDirty);
    }, [isDirty, onDirtyChange]);

    useEffect(() => () => onDirtyChange('ideas', false), [onDirtyChange]);

    const suggest = (): void => {
        aiForm.submit(() =>
            studio.suggest.mutate(aiForm.form.data, {
                onSuccess: () => router.reload({ only: ['ideas'] }),
                onError: (error) => {
                    if (!(error instanceof HttpRequestError)) {
                        return;
                    }

                    for (const [field, message] of Object.entries(error.fieldErrors)) {
                        if (Object.hasOwn(aiForm.form.data, field)) {
                            aiForm.form.setError(field as keyof typeof aiForm.form.data, message);
                        }
                    }
                },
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
            onHttpException: (response: { status: number }) => {
                setDeleteError(httpErrorCopy(response.status));

                return false;
            },
            onNetworkError: () => {
                setDeleteError(NETWORK_ERROR_COPY);

                return false;
            },
            onSuccess: () => {
                setPendingDelete(null);
                router.reload({ only: ['ideas'] });
            },
            onFinish: () => setDeleting(false),
        });
    };

    const suggestError =
        studio.suggest.error instanceof HttpRequestError &&
        Object.keys(studio.suggest.error.fieldErrors).length > 0
            ? null
            : studio.suggest.error;

    return (
        <div className="flex flex-col gap-4">
            {canCreate ? (
                <Card>
                    <CardHeader>
                        <CardTitle
                            role="heading"
                            aria-level={2}
                            className="flex items-center gap-2"
                        >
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

                            {suggestError !== null ? (
                                <p
                                    role="alert"
                                    className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                                >
                                    {suggestError.message}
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
                        <CardTitle
                            role="heading"
                            aria-level={2}
                            className="flex items-center gap-2"
                        >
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
                    <CardTitle role="heading" aria-level={2} className="flex items-center gap-2">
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
                                                className="shrink-0 px-1.5 py-0"
                                            >
                                                {idea.source === 'ai' ? 'AI' : 'Manual'}
                                            </Tag>
                                            {idea.platform !== null ? (
                                                <span className="text-xs text-surface-500 dark:text-surface-400">
                                                    {platformLabel(idea.platform)}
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
                                            aria-label={`Use ${idea.title}`}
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

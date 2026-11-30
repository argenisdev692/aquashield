import { CornerDownRight, Image as ImageIcon, RotateCcw, Sparkles, Wand2 } from 'lucide-react';
import { useId, useState } from 'react';
import { FieldShell, SelectField, TextField } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import {
    usePostAiStudio,
    type PostAiDraft,
    type PostAiOptions,
    type PostAiProviderOption,
    type PostAiTopicIdea,
    type PostImageMode,
} from '../hooks/usePostAiStudio';

interface PostAiStudioProps {
    aiOptions: PostAiOptions;
    categoryUuid: string;
    disabled?: boolean;
    onApply: (draft: PostAiDraft, generationUuid: string) => void;
}

const imageModeOptions: { value: PostImageMode; label: string }[] = [
    { value: 'full', label: 'Branded cover — text and artwork' },
    { value: 'base', label: 'Background plate only' },
    { value: 'none', label: 'No image call — prompts only' },
];

function providerLabel(option: PostAiProviderOption): string {
    const notes: string[] = [];

    if (option.is_default) {
        notes.push('default');
    }

    if (option.reserved_for_evaluation) {
        notes.push('reserved for quality review');
    } else if (!option.configured) {
        notes.push('not configured');
    }

    return notes.length === 0 ? option.label : `${option.label} — ${notes.join(', ')}`;
}

const errorMessage = (error: Error | null): string | null =>
    error === null ? null : error.message;

export default function PostAiStudio({
    aiOptions,
    categoryUuid,
    disabled = false,
    onApply,
}: PostAiStudioProps) {
    const providerFieldId = useId();
    const [open, setOpen] = useState(false);
    const [provider, setProvider] = useState<string>(
        () =>
            aiOptions.providers.find((option) => option.is_default)?.value ??
            aiOptions.providers[0]?.value ??
            '',
    );
    const [topic, setTopic] = useState('');
    const [angle, setAngle] = useState('');
    const [keyTrend, setKeyTrend] = useState('');
    const [imageMode, setImageMode] = useState<PostImageMode>('full');
    const { topics, start, generation, isGenerating, reset } = usePostAiStudio();

    const selectedProvider =
        aiOptions.providers.find((option) => option.value === provider) ?? null;
    const defaultProvider =
        aiOptions.providers.find((option) => option.is_default) ?? selectedProvider;
    const providerUsable =
        selectedProvider !== null &&
        selectedProvider.configured &&
        !selectedProvider.reserved_for_evaluation;
    const trimmedTopic = topic.trim();
    const canGenerate = providerUsable && trimmedTopic !== '' && !isGenerating && !disabled;
    const canFindTopics = providerUsable && categoryUuid !== '' && !topics.isPending && !disabled;

    const generationData = generation.data;
    const result =
        generationData !== undefined && generationData.is_terminal ? generationData.result : null;
    const progress = generationData?.progress ?? 0;
    const startError = errorMessage(start.error);
    const topicsError = errorMessage(topics.error);
    const statusError = errorMessage(generation.error);

    const chooseIdea = (idea: PostAiTopicIdea): void => {
        setTopic(idea.title);
        setAngle(idea.angle);
        setKeyTrend(idea.key_trend);
    };

    const findTopics = (): void => {
        if (!canFindTopics) {
            return;
        }

        topics.mutate({
            category_uuid: categoryUuid,
            topic: trimmedTopic === '' ? null : trimmedTopic,
            provider,
        });
    };

    const generate = (): void => {
        if (!canGenerate) {
            return;
        }

        start.mutate({
            topic: trimmedTopic,
            angle: angle.trim() === '' ? null : angle.trim(),
            key_trend: keyTrend.trim() === '' ? null : keyTrend.trim(),
            image_mode: imageMode,
            provider,
        });
    };

    const apply = (): void => {
        if (result === null || generationData === undefined) {
            return;
        }

        onApply(result, generationData.uuid);
        setOpen(false);
    };

    const startOver = (): void => {
        reset();
        setTopic('');
        setAngle('');
        setKeyTrend('');
    };

    return (
        <>
            <Card className="border-aq-accent/30 bg-aq-accent/5">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <Sparkles className="size-4 text-aq-accent-text" aria-hidden="true" />
                        Write with AI
                    </CardTitle>
                    <CardDescription>
                        Draft the article and its cover in one reviewed run, then edit it here
                        before saving. Nothing publishes automatically.
                    </CardDescription>
                </CardHeader>
                <CardContent className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-xs text-surface-500 dark:text-surface-300">
                        Default writer: {defaultProvider?.label ?? 'not configured'}
                    </p>
                    <Button
                        type="button"
                        variant="default"
                        size="sm"
                        onClick={() => setOpen(true)}
                        disabled={disabled || aiOptions.providers.length === 0}
                    >
                        <Wand2 aria-hidden="true" />
                        Generate a draft
                    </Button>
                </CardContent>
            </Card>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[88vh] overflow-y-auto sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>Draft with AI</DialogTitle>
                        <DialogDescription>
                            Pick the writing provider, research a topic, then generate a draft with
                            an optional branded cover. You review every field before it touches the
                            form.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4 md:grid-cols-2">
                        <FieldShell
                            id={providerFieldId}
                            label="AI provider"
                            name="ai_provider"
                            hint="Model ids stay pinned per provider. The reviewer always runs on a different provider."
                        >
                            {({ describedBy, invalid }) => (
                                <Select
                                    value={provider}
                                    onValueChange={(value) => {
                                        if (typeof value === 'string') {
                                            setProvider(value);
                                        }
                                    }}
                                    items={aiOptions.providers.map((option) => ({
                                        value: option.value,
                                        label: providerLabel(option),
                                    }))}
                                >
                                    <SelectTrigger
                                        id={providerFieldId}
                                        className="h-10 w-full"
                                        aria-describedby={describedBy}
                                        aria-invalid={invalid || undefined}
                                    >
                                        <SelectValue>
                                            {selectedProvider === null
                                                ? 'Choose a provider'
                                                : providerLabel(selectedProvider)}
                                        </SelectValue>
                                    </SelectTrigger>
                                    <SelectContent>
                                        {aiOptions.providers.map((option) => (
                                            <SelectItem
                                                key={option.value}
                                                value={option.value}
                                                disabled={
                                                    !option.configured ||
                                                    option.reserved_for_evaluation
                                                }
                                            >
                                                {providerLabel(option)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}
                        </FieldShell>

                        <SelectField
                            label="Cover mode"
                            name="ai_image_mode"
                            value={imageMode}
                            onChange={(value) => {
                                if (value === 'full' || value === 'base' || value === 'none') {
                                    setImageMode(value);
                                }
                            }}
                            options={imageModeOptions}
                            hint={`Cover model: ${aiOptions.image_provider} · ${aiOptions.image_model} (${aiOptions.image_size}).`}
                            disabled={isGenerating || disabled}
                        />
                    </div>

                    {selectedProvider !== null && selectedProvider.reserved_for_evaluation ? (
                        <p
                            role="status"
                            className="rounded-lg bg-aq-warning/10 p-3 text-xs text-aq-warning-strong"
                        >
                            {selectedProvider.label} is reserved for the independent quality review.
                            Choose another provider to write with.
                        </p>
                    ) : null}

                    {selectedProvider !== null && !selectedProvider.configured ? (
                        <p
                            role="alert"
                            className="rounded-lg bg-aq-danger/10 p-3 text-xs text-aq-danger-strong"
                        >
                            No API key is configured for {selectedProvider.label}. Set it in the
                            environment before generating.
                        </p>
                    ) : null}

                    <div className="flex flex-col gap-4">
                        <div className="flex flex-col gap-2 sm:flex-row sm:items-end">
                            <div className="min-w-0 flex-1">
                                <TextField
                                    label="Topic"
                                    name="ai_topic"
                                    value={topic}
                                    onChange={setTopic}
                                    placeholder="How to document water damage correctly"
                                    maxLength={255}
                                    required
                                    disabled={isGenerating || disabled}
                                />
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={findTopics}
                                disabled={!canFindTopics}
                            >
                                <Sparkles aria-hidden="true" />
                                {topics.isPending ? 'Researching…' : 'Find topics'}
                            </Button>
                        </div>

                        {categoryUuid === '' ? (
                            <p
                                role="status"
                                className="text-xs text-surface-500 dark:text-surface-300"
                            >
                                Choose an active category first — topic research is scoped to it.
                            </p>
                        ) : null}

                        {topicsError !== null ? (
                            <p
                                role="alert"
                                className="rounded-lg bg-aq-danger/10 p-3 text-xs text-aq-danger-strong"
                            >
                                {topicsError}
                            </p>
                        ) : null}

                        {topics.data !== undefined && topics.data.length > 0 ? (
                            <section
                                aria-label="Topic ideas"
                                className="rounded-xl border border-aq-content-line"
                            >
                                <header className="border-b border-aq-content-line px-3 py-2 text-xs font-medium text-surface-600 dark:text-surface-300">
                                    Ten research-backed ideas — choose one to fill the topic fields.
                                </header>
                                <ul className="max-h-64 overflow-y-auto p-1">
                                    {topics.data.map((idea, index) => (
                                        <li key={`${index}-${idea.title}`}>
                                            <button
                                                type="button"
                                                onClick={() => chooseIdea(idea)}
                                                className="flex w-full flex-col gap-1 rounded-lg p-2 text-left transition-colors hover:bg-surface-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus dark:hover:bg-surface-800"
                                            >
                                                <span className="flex items-start gap-2 text-sm font-medium text-surface-900 dark:text-surface-0">
                                                    <CornerDownRight
                                                        className="mt-0.5 size-3.5 shrink-0 text-aq-accent-text"
                                                        aria-hidden="true"
                                                    />
                                                    {idea.title}
                                                </span>
                                                <span className="pl-5.5 text-xs text-surface-500 dark:text-surface-300">
                                                    {idea.hook} · Virality {idea.estimated_virality}{' '}
                                                    · ROI {idea.estimated_roi} · E-E-A-T{' '}
                                                    {idea.eeat_potential}
                                                </span>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        ) : null}

                        <div className="grid gap-4 md:grid-cols-2">
                            <TextField
                                label="Angle"
                                name="ai_angle"
                                value={angle}
                                onChange={setAngle}
                                placeholder="Prevention"
                                maxLength={500}
                                disabled={isGenerating || disabled}
                            />
                            <TextField
                                label="Key trend"
                                name="ai_key_trend"
                                value={keyTrend}
                                onChange={setKeyTrend}
                                placeholder="Predictive inspections"
                                maxLength={255}
                                disabled={isGenerating || disabled}
                            />
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            <Button type="button" onClick={generate} disabled={!canGenerate}>
                                <Wand2 aria-hidden="true" />
                                {isGenerating ? 'Generating…' : 'Generate draft and cover'}
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={startOver}
                                disabled={isGenerating || disabled}
                            >
                                <RotateCcw aria-hidden="true" />
                                Start over
                            </Button>
                            <span className="text-xs text-surface-500 dark:text-surface-300">
                                Daily budget: {aiOptions.daily_generations} drafts ·{' '}
                                {aiOptions.daily_topic_requests} topic requests per user.
                            </span>
                        </div>

                        {startError !== null ? (
                            <p
                                role="alert"
                                className="rounded-lg bg-aq-danger/10 p-3 text-xs text-aq-danger-strong"
                            >
                                {startError}
                            </p>
                        ) : null}

                        {statusError !== null ? (
                            <p
                                role="alert"
                                className="rounded-lg bg-aq-danger/10 p-3 text-xs text-aq-danger-strong"
                            >
                                {statusError}
                            </p>
                        ) : null}

                        {generationData !== undefined ? (
                            <section
                                aria-label="Generation progress"
                                className="rounded-xl border border-aq-content-line p-3"
                            >
                                <div className="flex flex-wrap items-baseline justify-between gap-2">
                                    <p className="text-sm font-medium text-surface-900 dark:text-surface-0">
                                        {generationData.label}
                                    </p>
                                    <p className="text-xs text-surface-500 dark:text-surface-300">
                                        {generationData.status.replaceAll('_', ' ')}
                                        {generationData.max_iterations > 0
                                            ? ` · review ${generationData.iteration}/${generationData.max_iterations}`
                                            : ''}
                                    </p>
                                </div>
                                <div
                                    role="progressbar"
                                    aria-label="Generation progress"
                                    aria-valuemin={0}
                                    aria-valuemax={100}
                                    aria-valuenow={progress}
                                    className="mt-2 h-1.5 overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                                >
                                    <span
                                        className="block h-full rounded-full bg-aq-accent transition-[width] duration-300 motion-reduce:transition-none"
                                        style={{
                                            width: `${Math.min(100, Math.max(0, progress))}%`,
                                        }}
                                    />
                                </div>
                                {generationData.stage_message !== null ? (
                                    <p className="mt-2 text-xs text-surface-500 dark:text-surface-300">
                                        {generationData.stage_message}
                                    </p>
                                ) : null}
                                {generationData.error_message !== null ? (
                                    <p role="alert" className="mt-2 text-xs text-aq-danger-strong">
                                        {generationData.error_message}
                                    </p>
                                ) : null}
                            </section>
                        ) : null}

                        {result !== null ? (
                            <section
                                aria-label="Generated draft"
                                className="flex flex-col gap-4 rounded-xl border border-aq-accent/40 p-4"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <h3 className="text-sm font-semibold text-surface-900 dark:text-surface-0">
                                            {result.title}
                                        </h3>
                                        <p className="mt-1 text-xs text-surface-500 dark:text-surface-300">
                                            Written by {result.provider} · reviewed by{' '}
                                            {result.evaluator_provider} ·{' '}
                                            {result.iterations_required} iteration
                                            {result.iterations_required === 1 ? '' : 's'}
                                        </p>
                                    </div>
                                    <Button type="button" size="sm" onClick={apply}>
                                        <CornerDownRight aria-hidden="true" />
                                        Use this draft
                                    </Button>
                                </div>

                                {result.quality_warning ? (
                                    <p
                                        role="status"
                                        className="rounded-lg bg-aq-warning/10 p-3 text-xs text-aq-warning-strong"
                                    >
                                        {result.quality_warning_message ??
                                            'The review did not clear every threshold. Edit before publishing.'}
                                    </p>
                                ) : null}

                                {result.image_error !== null ? (
                                    <p
                                        role="alert"
                                        className="rounded-lg bg-aq-warning/10 p-3 text-xs text-aq-warning-strong"
                                    >
                                        The text draft is ready, but the cover failed:{' '}
                                        {result.image_error}
                                    </p>
                                ) : null}

                                {result.cover_image_url !== null ? (
                                    <img
                                        src={result.cover_image_url}
                                        alt={`Generated cover for ${result.title}`}
                                        className="aspect-video w-full rounded-lg object-cover"
                                    />
                                ) : (
                                    <p className="flex items-center gap-2 text-xs text-surface-500 dark:text-surface-300">
                                        <ImageIcon className="size-4" aria-hidden="true" />
                                        No cover was rendered in this run.
                                    </p>
                                )}

                                <dl className="grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
                                    <Score label="SEO" value={result.seo_score} />
                                    <Score label="E-E-A-T" value={result.eeat_score} />
                                    <Score
                                        label="Human writing"
                                        value={result.human_writing_index}
                                    />
                                    <Score label="AI risk" value={result.ai_detection_risk} />
                                </dl>

                                {result.optimization_suggestions.length > 0 ? (
                                    <details className="text-xs text-surface-600 dark:text-surface-300">
                                        <summary className="cursor-pointer font-medium">
                                            Review suggestions (
                                            {result.optimization_suggestions.length})
                                        </summary>
                                        <ul className="mt-2 list-disc space-y-1 pl-5">
                                            {result.optimization_suggestions.map(
                                                (suggestion, index) => (
                                                    <li key={`${index}-${suggestion}`}>
                                                        {suggestion}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </details>
                                ) : null}
                            </section>
                        ) : null}
                    </div>

                    <DialogFooter>
                        <p className="mr-auto text-xs text-surface-500 dark:text-surface-300">
                            Applying a draft fills the form and links this post to the generation so
                            the AI metadata and cover are kept on save.
                        </p>
                        <Button type="button" variant="outline" onClick={() => setOpen(false)}>
                            Close
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function Score({ label, value }: { label: string; value: number }) {
    const score = Math.min(100, Math.max(0, value));

    return (
        <div className="flex flex-col gap-1">
            <dt className="font-medium text-surface-700 dark:text-surface-200">{label}</dt>
            <dd className="tabular-nums text-surface-500 dark:text-surface-300">{score}/100</dd>
        </div>
    );
}

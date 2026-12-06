import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, RefreshCw, RotateCcw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import {
    CheckboxField,
    DateTimeField,
    FormErrorSummary,
    SelectField,
    StickyFormBar,
    TagsField,
    TextareaField,
    TextField,
    UnsavedChangesDialog,
} from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/date';
import { cn } from '@/lib/utils';
import { useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { httpErrorCopy, NETWORK_ERROR_COPY } from '@/lib/inertia-errors';
import { useNavigationGuard } from '@/lib/leave-guard';
import {
    contentStatusOptions,
    editContentSchema,
    imageModeOptions,
    platformCharacterLimits,
    statusLabel,
    statusVariant,
    toDateTimeLocal,
    toUtcIso,
    type EditContentForm,
} from '@/Modules/SocialMedia/schemas/socialMedia';
import { useSocialMediaPlatformImage } from '@/Modules/SocialMedia/hooks/useSocialMediaPlatformImage';

type Content = Modules.SocialMedia.Application.DTOs.SocialMediaContentData;

type EditProps = {
    content: Content;
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
    canPublish: boolean;
};

type DialogAction = 'publish' | 'delete' | 'restore' | null;

export default function SocialMediaEdit({
    content,
    canUpdate,
    canDelete,
    canRestore,
    canPublish,
}: EditProps) {
    const editable = content.status !== 'generating' && !content.is_suspended;
    const scoreEntries =
        content.scores === null
            ? []
            : [
                  { label: 'Human writing', score: content.scores.human_writing_index },
                  { label: 'Virality', score: content.scores.virality_score },
                  { label: 'Engagement', score: content.scores.engagement_score },
                  { label: 'ROI', score: content.scores.roi_score },
                  { label: 'Trend alignment', score: content.scores.trend_alignment },
              ];
    const initial: EditContentForm = {
        headline: content.headline ?? '',
        body: content.body ?? '',
        call_to_action: content.call_to_action ?? '',
        hashtags: content.hashtags,
        status: content.status as EditContentForm['status'],
        scheduled_at: toDateTimeLocal(content.scheduled_at),
        platforms: content.platforms.map((platform) => ({
            platform: platform.platform,
            adapted_content: platform.adapted_content,
            hashtags: platform.hashtags,
            is_thread: platform.is_thread,
            thread_tweets: platform.thread_tweets,
            image_url: platform.image_url,
        })),
    };
    const form = useZodForm({ initial, schema: editContentSchema });
    const navigationGuard = useNavigationGuard(form.form.isDirty);
    useUnsavedChangesWarning(form.form.isDirty);
    // Fixed at mount, like the Posts form: the picker greys out days already gone,
    // and the Zod schema (then the server) still rejects a past start.
    const [minimumSchedule] = useState(() => toDateTimeLocal(new Date().toISOString()));
    const [dialog, setDialog] = useState<DialogAction>(null);
    const [pending, setPending] = useState(false);
    const [dialogError, setDialogError] = useState<string | null>(null);
    const [imageMode, setImageMode] = useState<'full' | 'base'>('full');
    const [regeneratedImages, setRegeneratedImages] = useState<Record<string, string>>({});
    const [renderingPlatform, setRenderingPlatform] = useState<string | null>(null);
    const regenerate = useSocialMediaPlatformImage();

    const updatePlatform = (
        index: number,
        patch: Partial<EditContentForm['platforms'][number]>,
    ): void => {
        form.setField(
            'platforms',
            form.form.data.platforms.map((platform, current) =>
                current === index ? { ...platform, ...patch } : platform,
            ),
        );
    };

    const save = (): void => {
        form.submit(() => {
            form.form.transform((data) => ({
                ...data,
                scheduled_at: data.status === 'scheduled' ? toUtcIso(data.scheduled_at) : null,
            }));
            form.form.put(`/social-media/${content.uuid}`, { preserveScroll: true });
        });
    };

    const confirmDialog = (): void => {
        if (dialog === null || pending) {
            return;
        }

        setPending(true);
        setDialogError(null);

        const options = {
            preserveScroll: true,
            onError: (errors: Record<string, string>) =>
                setDialogError(Object.values(errors)[0] ?? 'The action could not be completed.'),
            onHttpException: (response: { status: number }) => {
                setDialogError(httpErrorCopy(response.status));

                return false;
            },
            onNetworkError: () => {
                setDialogError(NETWORK_ERROR_COPY);

                return false;
            },
            onSuccess: () => {
                setDialog(null);

                if (dialog === 'publish') {
                    form.form.setData('status', 'published');
                    form.form.setDefaults('status', 'published');
                }
            },
            onFinish: () => setPending(false),
        };

        if (dialog === 'publish') {
            router.post(`/social-media/${content.uuid}/publish`, { confirm: true }, options);
        } else if (dialog === 'restore') {
            router.post(`/social-media/${content.uuid}/restore`, {}, options);
        } else {
            router.delete(`/social-media/${content.uuid}`, options);
        }
    };

    return (
        <AppLayout
            title="Review social media content"
            subtitle="Edit the master copy, schedule it, or publish after the quality gate."
            actions={
                <Button
                    render={<Link href="/social-media" />}
                    nativeButton={false}
                    variant="outline"
                    size="header"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    Back to list
                </Button>
            }
        >
            <Head title="Review social media content" />

            <div className="flex flex-col gap-4">
                <Card>
                    {content.cover_image_url !== null ? (
                        <img
                            src={content.cover_image_url}
                            alt={`Cover artwork for ${content.topic}`}
                            title={content.cover_image_prompt ?? undefined}
                            loading="lazy"
                            decoding="async"
                            className="aspect-video w-full object-cover"
                        />
                    ) : null}
                    <CardHeader className="gap-2">
                        <div className="flex flex-wrap items-center gap-2">
                            <Tag
                                variant={
                                    content.is_suspended
                                        ? 'destructive'
                                        : statusVariant(content.status)
                                }
                            >
                                {content.is_suspended ? 'Suspended' : statusLabel(content.status)}
                            </Tag>
                            {content.all_scores_pass ? (
                                <Tag variant="success">Scores passed</Tag>
                            ) : null}
                            <span className="text-xs text-surface-500 dark:text-surface-300">
                                {content.provider} · {content.language} ·{' '}
                                {content.funnel_stage.toUpperCase()}
                            </span>
                            {content.overall_score_avg !== null ? (
                                <span className="text-xs text-surface-500 dark:text-surface-300">
                                    Score {content.overall_score_avg}/100
                                </span>
                            ) : null}
                        </div>
                        <CardTitle role="heading" aria-level={2} className="text-lg">
                            {content.topic}
                        </CardTitle>
                        <CardDescription>
                            {content.published_at !== null
                                ? `Published ${formatDateTime(content.published_at)}`
                                : content.scheduled_at !== null
                                  ? `Scheduled ${formatDateTime(content.scheduled_at)}`
                                  : `Created ${formatDateTime(content.created_at)}`}
                            {content.cover_image_url !== null ? (
                                <span className="mt-1 block text-xs">
                                    Cover artwork is generated with the package; per-platform
                                    graphics can be regenerated individually.
                                </span>
                            ) : null}
                        </CardDescription>
                    </CardHeader>
                    {content.scores !== null ? (
                        <CardContent>
                            <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-5">
                                {scoreEntries.map(({ label, score }) => (
                                    <div
                                        key={label}
                                        className="rounded-lg border border-aq-content-line bg-surface-50 p-2.5 dark:bg-surface-900"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="text-xs font-medium text-surface-700 dark:text-surface-200">
                                                {label}
                                            </span>
                                            <Tag
                                                variant={score.passes ? 'success' : 'warning'}
                                                className="px-1.5 py-0"
                                            >
                                                {score.value}/{score.threshold}
                                            </Tag>
                                        </div>
                                        <p className="mt-1 line-clamp-2 text-xs text-surface-500 dark:text-surface-300">
                                            {score.explanation}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    ) : null}
                    {content.quality_warning_message !== null ? (
                        <CardContent>
                            <p className="rounded-lg border border-aq-warning/40 bg-aq-warning/5 px-3 py-2 text-sm text-aq-warning-strong">
                                {content.quality_warning_message}
                            </p>
                        </CardContent>
                    ) : null}
                </Card>

                {!editable ? (
                    content.is_suspended ? (
                        <Card>
                            <CardHeader>
                                <CardTitle role="heading" aria-level={2}>
                                    This package is suspended
                                </CardTitle>
                                <CardDescription>
                                    It is hidden from the public feed and the active list. Restore
                                    it to continue editing or publishing.
                                </CardDescription>
                            </CardHeader>
                            {canRestore ? (
                                <CardContent>
                                    <Button
                                        type="button"
                                        onClick={() => {
                                            setDialogError(null);
                                            setDialog('restore');
                                        }}
                                    >
                                        <RotateCcw className="size-4" aria-hidden="true" />
                                        Restore package
                                    </Button>
                                </CardContent>
                            ) : null}
                        </Card>
                    ) : (
                        <Card>
                            <CardHeader>
                                <CardTitle role="heading" aria-level={2}>
                                    This package is generating
                                </CardTitle>
                                <CardDescription>
                                    Wait for the quality loop to finish before editing. The list
                                    view still supports suspend.
                                </CardDescription>
                            </CardHeader>
                        </Card>
                    )
                ) : (
                    <Card>
                        <CardHeader>
                            <CardTitle role="heading" aria-level={2}>
                                Copy and lifecycle
                            </CardTitle>
                            <CardDescription>
                                Per-platform copy is generated; this form edits the master package
                                shown on the list and in the public feed.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                noValidate
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    save();
                                }}
                                className="flex flex-col gap-4"
                            >
                                <FormErrorSummary
                                    errors={form.errors}
                                    submitAttempts={form.submitAttempts}
                                />

                                <TextField
                                    label="Headline"
                                    name="headline"
                                    value={form.form.data.headline}
                                    onChange={(value) => form.setField('headline', value)}
                                    onBlur={() => form.touch('headline')}
                                    error={form.errors.headline}
                                    required
                                    maxLength={255}
                                    disabled={!canUpdate}
                                />

                                <TextareaField
                                    label="Body"
                                    name="body"
                                    value={form.form.data.body}
                                    onChange={(value) => form.setField('body', value)}
                                    onBlur={() => form.touch('body')}
                                    error={form.errors.body}
                                    rows={8}
                                    required
                                    disabled={!canUpdate}
                                />

                                <TextField
                                    label="Call to action"
                                    name="call_to_action"
                                    value={form.form.data.call_to_action}
                                    onChange={(value) => form.setField('call_to_action', value)}
                                    onBlur={() => form.touch('call_to_action')}
                                    error={form.errors.call_to_action}
                                    required
                                    maxLength={500}
                                    disabled={!canUpdate}
                                />

                                <TagsField
                                    label="Hashtags"
                                    name="hashtags"
                                    value={form.form.data.hashtags}
                                    onChange={(value) => form.setField('hashtags', value)}
                                    error={form.fieldError('hashtags')}
                                    maxTags={20}
                                    hint="Up to 20; each tag is capped at 50 characters."
                                    disabled={!canUpdate}
                                />

                                {form.form.data.platforms.length > 0 ? (
                                    <div className="flex flex-col gap-3">
                                        <div>
                                            <h3 className="text-sm font-semibold text-surface-900 dark:text-surface-0">
                                                Per-platform copy
                                            </h3>
                                            <p className="text-xs text-surface-500 dark:text-surface-300">
                                                Edit the adapted copy for each network. Images and
                                                image prompts are preserved unless you regenerate
                                                one.
                                            </p>
                                        </div>

                                        {form.errors.platforms ? (
                                            <p
                                                role="alert"
                                                className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                                            >
                                                {form.errors.platforms}
                                            </p>
                                        ) : null}

                                        {canUpdate ? (
                                            <>
                                                <SelectField
                                                    label="Image regeneration mode"
                                                    name="image_regeneration_mode"
                                                    value={imageMode}
                                                    onChange={(value) =>
                                                        setImageMode(
                                                            value === 'base' ? 'base' : 'full',
                                                        )
                                                    }
                                                    options={imageModeOptions
                                                        .filter((option) => option.value !== 'none')
                                                        .map((option) => ({ ...option }))}
                                                    hint="Full renders one new image; base renders a palette plate."
                                                />

                                                {regenerate.error !== null ? (
                                                    <p
                                                        role="alert"
                                                        className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                                                    >
                                                        {regenerate.error.message}
                                                    </p>
                                                ) : null}
                                            </>
                                        ) : null}

                                        {form.form.data.platforms.map((platform, index) => {
                                            const limit =
                                                platformCharacterLimits[platform.platform];
                                            const overLimit =
                                                limit !== undefined &&
                                                platform.adapted_content.length > limit;

                                            return (
                                                <div
                                                    key={platform.platform}
                                                    className="flex flex-col gap-3 rounded-lg border border-aq-content-line bg-surface-50 p-3 dark:bg-surface-900"
                                                >
                                                    <div className="flex items-center justify-between gap-2">
                                                        <h3 className="text-sm">
                                                            <Tag
                                                                variant="outline"
                                                                className="w-fit"
                                                            >
                                                                {platform.platform}
                                                            </Tag>
                                                        </h3>
                                                        <span
                                                            className={cn(
                                                                'text-xs tabular-nums text-surface-500 dark:text-surface-300',
                                                                overLimit &&
                                                                    'font-medium text-aq-danger-strong',
                                                            )}
                                                            title="Network character guidance; limits can change."
                                                        >
                                                            {platform.adapted_content.length}
                                                            {limit === undefined
                                                                ? ''
                                                                : ` / ${limit}`}{' '}
                                                            characters
                                                        </span>
                                                    </div>

                                                    {(regeneratedImages[platform.platform] ??
                                                        platform.image_url) !== null ? (
                                                        <img
                                                            src={
                                                                regeneratedImages[
                                                                    platform.platform
                                                                ] ??
                                                                platform.image_url ??
                                                                undefined
                                                            }
                                                            alt=""
                                                            loading="lazy"
                                                            decoding="async"
                                                            className="h-32 w-full rounded-md object-cover"
                                                        />
                                                    ) : null}

                                                    {canUpdate ? (
                                                        <div>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                disabled={regenerate.isPending}
                                                                aria-label={`Regenerate ${platform.platform} image`}
                                                                onClick={() => {
                                                                    setRenderingPlatform(
                                                                        platform.platform,
                                                                    );
                                                                    regenerate.mutate(
                                                                        {
                                                                            uuid: content.uuid,
                                                                            platform:
                                                                                platform.platform,
                                                                            imageMode,
                                                                        },
                                                                        {
                                                                            onSuccess: (
                                                                                updated,
                                                                            ) => {
                                                                                const imageUrl =
                                                                                    updated.platforms.find(
                                                                                        (entry) =>
                                                                                            entry.platform ===
                                                                                            platform.platform,
                                                                                    )?.image_url;

                                                                                if (
                                                                                    imageUrl !==
                                                                                        null &&
                                                                                    imageUrl !==
                                                                                        undefined
                                                                                ) {
                                                                                    setRegeneratedImages(
                                                                                        (
                                                                                            current,
                                                                                        ) => ({
                                                                                            ...current,
                                                                                            [platform.platform]:
                                                                                                imageUrl,
                                                                                        }),
                                                                                    );
                                                                                }
                                                                            },
                                                                            onSettled: () =>
                                                                                setRenderingPlatform(
                                                                                    null,
                                                                                ),
                                                                        },
                                                                    );
                                                                }}
                                                            >
                                                                <RefreshCw
                                                                    className="size-3.5"
                                                                    aria-hidden="true"
                                                                />
                                                                {renderingPlatform ===
                                                                platform.platform
                                                                    ? 'Rendering…'
                                                                    : 'Regenerate image'}
                                                            </Button>
                                                        </div>
                                                    ) : null}

                                                    <TextareaField
                                                        label={`${platform.platform} copy`}
                                                        name={`platforms.${index}.adapted_content`}
                                                        value={platform.adapted_content}
                                                        onChange={(value) =>
                                                            updatePlatform(index, {
                                                                adapted_content: value,
                                                            })
                                                        }
                                                        error={form.fieldError(
                                                            `platforms.${index}.adapted_content`,
                                                        )}
                                                        rows={4}
                                                        maxLength={5000}
                                                        required
                                                        disabled={!canUpdate}
                                                    />

                                                    <TagsField
                                                        label="Platform hashtags"
                                                        name={`platforms.${index}.hashtags`}
                                                        value={platform.hashtags}
                                                        onChange={(value) =>
                                                            updatePlatform(index, {
                                                                hashtags: value,
                                                            })
                                                        }
                                                        error={form.fieldError(
                                                            `platforms.${index}.hashtags`,
                                                        )}
                                                        maxTags={30}
                                                        disabled={!canUpdate}
                                                    />

                                                    {platform.platform === 'twitter' ? (
                                                        <CheckboxField
                                                            label="Publish as a thread"
                                                            name={`platforms.${index}.is_thread`}
                                                            checked={platform.is_thread}
                                                            onChange={(checked) =>
                                                                updatePlatform(index, {
                                                                    is_thread: checked,
                                                                })
                                                            }
                                                            hint="Each tweet is capped at 280 characters."
                                                            disabled={!canUpdate}
                                                        />
                                                    ) : null}

                                                    {platform.platform === 'twitter' &&
                                                    platform.is_thread ? (
                                                        <TextareaField
                                                            label="Thread tweets (one per line)"
                                                            name={`platforms.${index}.thread_tweets`}
                                                            value={platform.thread_tweets.join(
                                                                '\n',
                                                            )}
                                                            onChange={(value) =>
                                                                updatePlatform(index, {
                                                                    thread_tweets: value
                                                                        .split('\n')
                                                                        .map((tweet) =>
                                                                            tweet.trim(),
                                                                        )
                                                                        .filter(
                                                                            (tweet) => tweet !== '',
                                                                        ),
                                                                })
                                                            }
                                                            error={form.fieldError(
                                                                `platforms.${index}.thread_tweets`,
                                                            )}
                                                            rows={4}
                                                            maxLength={7000}
                                                            disabled={!canUpdate}
                                                        />
                                                    ) : null}
                                                </div>
                                            );
                                        })}
                                    </div>
                                ) : null}

                                {content.status === 'published' ? (
                                    <div className="rounded-lg border border-aq-content-line bg-surface-50 p-3 dark:bg-surface-900">
                                        <Tag variant="success">Published</Tag>
                                        <p className="mt-2 text-sm text-surface-600 dark:text-surface-300">
                                            Editing copy keeps this package live. Use the list view
                                            to suspend it.
                                        </p>
                                    </div>
                                ) : (
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <SelectField
                                            label="Status"
                                            name="status"
                                            value={form.form.data.status}
                                            onChange={(value) =>
                                                form.setField(
                                                    'status',
                                                    (value ?? 'ready') as EditContentForm['status'],
                                                )
                                            }
                                            options={contentStatusOptions.map((option) => ({
                                                ...option,
                                            }))}
                                            disabled={!canUpdate}
                                            required
                                        />
                                        <DateTimeField
                                            label="Scheduled at"
                                            name="scheduled_at"
                                            value={form.form.data.scheduled_at}
                                            onChange={(value) =>
                                                form.setField('scheduled_at', value)
                                            }
                                            onBlur={() => form.touch('scheduled_at')}
                                            error={form.errors.scheduled_at}
                                            hint="Local time. Converted to UTC when saved."
                                            min={minimumSchedule}
                                            disabled={!canUpdate}
                                            required={form.form.data.status === 'scheduled'}
                                        />
                                    </div>
                                )}

                                <div className="flex flex-wrap gap-2">
                                    {canPublish &&
                                    (content.status === 'ready' ||
                                        content.status === 'needs_review') ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={form.form.isDirty}
                                            title={
                                                form.form.isDirty
                                                    ? 'Save changes before publishing.'
                                                    : undefined
                                            }
                                            onClick={() => {
                                                setDialogError(null);
                                                setDialog('publish');
                                            }}
                                        >
                                            Publish
                                        </Button>
                                    ) : null}

                                    {canDelete ? (
                                        <Button
                                            type="button"
                                            variant="destructive"
                                            onClick={() => {
                                                setDialogError(null);
                                                setDialog('delete');
                                            }}
                                        >
                                            <Trash2 className="size-4" aria-hidden="true" />
                                            Suspend
                                        </Button>
                                    ) : null}
                                </div>

                                <StickyFormBar
                                    summary={content.topic}
                                    isDirty={form.form.isDirty}
                                    processing={form.form.processing}
                                    submitLabel="Save changes"
                                    disabled={!canUpdate}
                                    discardLabel="Discard changes"
                                    onDiscard={() => {
                                        form.form.reset();
                                        form.form.clearErrors();
                                    }}
                                />
                            </form>
                        </CardContent>
                    </Card>
                )}
            </div>

            <CrudDialog
                open={dialog !== null}
                onOpenChange={(open) => {
                    if (!open && !pending) {
                        setDialog(null);
                        setDialogError(null);
                    }
                }}
                title={
                    dialog === 'publish'
                        ? 'Publish this package?'
                        : dialog === 'restore'
                          ? 'Restore this package?'
                          : 'Suspend this package?'
                }
                description={
                    dialog === 'publish'
                        ? 'Publishing makes the package publicly visible. Confirm that the copy, artwork and CTA were reviewed.'
                        : dialog === 'restore'
                          ? 'The package returns to the active list with its previous status.'
                          : 'The package is soft-deleted and removed from the public feed.'
                }
                confirmLabel={
                    dialog === 'publish' ? 'Publish' : dialog === 'restore' ? 'Restore' : 'Suspend'
                }
                confirmVariant={dialog === 'delete' ? 'destructive' : 'default'}
                onConfirm={confirmDialog}
                loading={pending}
                error={dialogError}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    The action is recorded in the social media audit log.
                </p>
            </CrudDialog>

            <UnsavedChangesDialog guard={navigationGuard} />
        </AppLayout>
    );
}

import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, RefreshCw, Send, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import {
    FormErrorSummary,
    SelectField,
    TagsField,
    TextareaField,
    TextField,
} from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/date';
import { useZodForm } from '@/lib/forms';
import {
    contentStatusOptions,
    editContentSchema,
    imageModeOptions,
    statusLabel,
    statusVariant,
    type EditContentForm,
} from '@/Modules/SocialMedia/schemas/socialMedia';
import { useSocialMediaPlatformImage } from '@/Modules/SocialMedia/hooks/useSocialMediaStudio';

type Content = Modules.SocialMedia.Application.DTOs.SocialMediaContentData;

type EditProps = {
    content: Content;
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
    canPublish: boolean;
};

type DialogAction = 'publish' | 'delete' | null;

export default function SocialMediaEdit({ content, canUpdate, canDelete, canPublish }: EditProps) {
    const editable = content.status !== 'generating';
    const initial: EditContentForm = {
        headline: content.headline ?? '',
        body: content.body ?? '',
        call_to_action: content.call_to_action ?? '',
        hashtags: content.hashtags,
        status: content.status as EditContentForm['status'],
        scheduled_at: content.scheduled_at ?? '',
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
    const [dialog, setDialog] = useState<DialogAction>(null);
    const [pending, setPending] = useState(false);
    const [dialogError, setDialogError] = useState<string | null>(null);
    const [imageMode, setImageMode] = useState<'full' | 'base'>('full');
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
        form.submit(() => form.form.put(`/social-media/${content.uuid}`, { preserveScroll: true }));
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
            onSuccess: () => {
                setDialog(null);
                if (dialog === 'publish') {
                    router.visit(`/social-media/${content.uuid}/edit`);
                }
            },
            onFinish: () => setPending(false),
        };

        if (dialog === 'publish') {
            router.post(`/social-media/${content.uuid}/publish`, { confirm: true }, options);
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
                    <CardHeader className="gap-2">
                        <div className="flex flex-wrap items-center gap-2">
                            <Tag variant={statusVariant(content.status)}>
                                {statusLabel(content.status)}
                            </Tag>
                            <span className="text-xs text-surface-500 dark:text-surface-400">
                                {content.provider} · {content.language} ·{' '}
                                {content.funnel_stage.toUpperCase()}
                            </span>
                            {content.overall_score_avg !== null ? (
                                <span className="text-xs text-surface-500 dark:text-surface-400">
                                    Score {content.overall_score_avg}/100
                                </span>
                            ) : null}
                        </div>
                        <CardTitle>{content.topic}</CardTitle>
                        <CardDescription>
                            {content.published_at !== null
                                ? `Published ${formatDateTime(content.published_at)}`
                                : content.scheduled_at !== null
                                  ? `Scheduled ${formatDateTime(content.scheduled_at)}`
                                  : `Created ${formatDateTime(content.created_at)}`}
                        </CardDescription>
                    </CardHeader>
                    {content.quality_warning_message !== null ? (
                        <CardContent>
                            <p className="rounded-lg border border-aq-warning/40 bg-aq-warning/5 px-3 py-2 text-sm text-aq-warning-strong">
                                {content.quality_warning_message}
                            </p>
                        </CardContent>
                    ) : null}
                </Card>

                {!editable ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>This package is generating</CardTitle>
                            <CardDescription>
                                Wait for the quality loop to finish before editing. The list view
                                still supports suspend.
                            </CardDescription>
                        </CardHeader>
                    </Card>
                ) : (
                    <Card>
                        <CardHeader>
                            <CardTitle>Copy and lifecycle</CardTitle>
                            <CardDescription>
                                Per-platform copy is generated; this form edits the master package
                                shown on the list and in the public feed.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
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
                                />

                                <TagsField
                                    label="Hashtags"
                                    name="hashtags"
                                    value={form.form.data.hashtags}
                                    onChange={(value) => form.setField('hashtags', value)}
                                    error={form.errors.hashtags}
                                    maxTags={20}
                                    hint="Up to 20; each tag is capped at 50 characters."
                                />

                                {form.form.data.platforms.length > 0 ? (
                                    <div className="flex flex-col gap-3">
                                        <div>
                                            <h3 className="text-sm font-semibold text-surface-900 dark:text-surface-0">
                                                Per-platform copy
                                            </h3>
                                            <p className="text-xs text-surface-500 dark:text-surface-400">
                                                Edit the adapted copy for each network. Images and
                                                image prompts are preserved unless you regenerate
                                                one.
                                            </p>
                                        </div>

                                        <SelectField
                                            label="Image regeneration mode"
                                            name="image_regeneration_mode"
                                            value={imageMode}
                                            onChange={(value) =>
                                                setImageMode(value === 'base' ? 'base' : 'full')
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

                                        {form.form.data.platforms.map((platform, index) => (
                                            <div
                                                key={platform.platform}
                                                className="flex flex-col gap-3 rounded-lg border border-aq-content-line bg-surface-50 p-3 dark:bg-surface-900"
                                            >
                                                <Tag variant="outline" className="w-fit">
                                                    {platform.platform}
                                                </Tag>

                                                {platform.image_url !== null ? (
                                                    <img
                                                        src={platform.image_url}
                                                        alt=""
                                                        loading="lazy"
                                                        decoding="async"
                                                        className="h-32 w-full rounded-md object-cover"
                                                    />
                                                ) : null}

                                                <div>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={regenerate.isPending}
                                                        onClick={() =>
                                                            regenerate.mutate(
                                                                {
                                                                    uuid: content.uuid,
                                                                    platform: platform.platform,
                                                                    imageMode,
                                                                },
                                                                {
                                                                    onSuccess: () =>
                                                                        router.reload(),
                                                                },
                                                            )
                                                        }
                                                    >
                                                        <RefreshCw
                                                            className="size-3.5"
                                                            aria-hidden="true"
                                                        />
                                                        {regenerate.isPending
                                                            ? 'Rendering…'
                                                            : 'Regenerate image'}
                                                    </Button>
                                                </div>

                                                <TextareaField
                                                    label={`${platform.platform} copy`}
                                                    name={`platforms.${index}.adapted_content`}
                                                    value={platform.adapted_content}
                                                    onChange={(value) =>
                                                        updatePlatform(index, {
                                                            adapted_content: value,
                                                        })
                                                    }
                                                    error={
                                                        form.errors[
                                                            `platforms.${index}.adapted_content`
                                                        ]
                                                    }
                                                    rows={4}
                                                    maxLength={5000}
                                                    required
                                                />

                                                <TagsField
                                                    label="Platform hashtags"
                                                    name={`platforms.${index}.hashtags`}
                                                    value={platform.hashtags}
                                                    onChange={(value) =>
                                                        updatePlatform(index, { hashtags: value })
                                                    }
                                                    error={
                                                        form.errors[`platforms.${index}.hashtags`]
                                                    }
                                                    maxTags={30}
                                                />

                                                {platform.platform === 'twitter' &&
                                                platform.is_thread ? (
                                                    <TextareaField
                                                        label="Thread tweets (one per line)"
                                                        name={`platforms.${index}.thread_tweets`}
                                                        value={platform.thread_tweets.join('\n')}
                                                        onChange={(value) =>
                                                            updatePlatform(index, {
                                                                thread_tweets: value
                                                                    .split('\n')
                                                                    .map((tweet) => tweet.trim())
                                                                    .filter(
                                                                        (tweet) => tweet !== '',
                                                                    ),
                                                            })
                                                        }
                                                        error={
                                                            form.errors[
                                                                `platforms.${index}.thread_tweets`
                                                            ]
                                                        }
                                                        rows={4}
                                                        maxLength={7000}
                                                    />
                                                ) : null}
                                            </div>
                                        ))}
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
                                            required
                                        />
                                        <TextField
                                            label="Scheduled at (UTC)"
                                            name="scheduled_at"
                                            value={form.form.data.scheduled_at}
                                            onChange={(value) =>
                                                form.setField('scheduled_at', value)
                                            }
                                            error={form.errors.scheduled_at}
                                            hint="YYYY-MM-DD HH:MM — required when status is scheduled."
                                            placeholder="2026-12-01 14:00"
                                        />
                                    </div>
                                )}

                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="submit"
                                        disabled={!canUpdate || form.form.processing}
                                    >
                                        <Send className="size-4" aria-hidden="true" />
                                        Save changes
                                    </Button>

                                    {canPublish &&
                                    (content.status === 'ready' ||
                                        content.status === 'needs_review') ? (
                                        <Button
                                            type="button"
                                            variant="outline"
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
                title={dialog === 'publish' ? 'Publish this package?' : 'Suspend this package?'}
                description={
                    dialog === 'publish'
                        ? 'Publishing makes the package publicly visible. Confirm that the copy, artwork and CTA were reviewed.'
                        : 'The package is soft-deleted and removed from the public feed.'
                }
                confirmLabel={dialog === 'publish' ? 'Publish' : 'Suspend'}
                confirmVariant={dialog === 'publish' ? 'default' : 'destructive'}
                onConfirm={confirmDialog}
                loading={pending}
                error={dialogError}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    The action is recorded in the social media audit log.
                </p>
            </CrudDialog>
        </AppLayout>
    );
}

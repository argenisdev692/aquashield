import { router } from '@inertiajs/react';
import { ImageIcon, Mic, RefreshCw, Trash2, Video } from 'lucide-react';
import { useEffect, useEffectEvent, useState } from 'react';
import CrudDialog from '@/Components/DataTable/CrudDialog';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import { FormErrorSummary, NumberField, TextareaField, TextField } from '@/Components/Forms';
import { httpErrorCopy, NETWORK_ERROR_COPY } from '@/lib/inertia-errors';
import { useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { campaignSceneSchema } from '@/Modules/Campaigns/schemas/campaignScene';
import { derivedSceneStatus } from '@/Modules/Campaigns/sceneStatus';
import type { CampaignScene } from '@/Modules/Campaigns/types';
import { previewAspectClass } from './previewAspect';

type SceneCardProps = {
    campaignUuid: string;
    scene: CampaignScene;
    /** Campaign canvas; the preview must never crop a 9:16 frame to 16:9. */
    aspectRatio: string;
    canEdit: boolean;
    canAssets: boolean;
    canVideo: boolean;
    /** Formatted per-scene share of the Gate 2 estimate, for the confirm dialog. */
    clipEstimateLabel: string;
    /** Refresh the Studio status panel after a scene action. */
    onAction?: () => void;
    /** Report this card's dirty draft to the Studio navigation guard. */
    onDirtyChange?: (dirty: boolean) => void;
};

const statusVariant = (status: string) => {
    if (status === 'failed') {
        return 'destructive' as const;
    }

    if (
        status === 'video_ready' ||
        status === 'assets_ready' ||
        status === 'image_ready' ||
        status === 'voiceover_ready'
    ) {
        return 'success' as const;
    }

    if (status === 'video_generating') {
        return 'warning' as const;
    }

    return 'outline' as const;
};

const firstError = (errors: Record<string, string>): string =>
    Object.values(errors)[0] ?? 'The action could not be completed. Try again.';

export default function SceneCard({
    campaignUuid,
    scene,
    aspectRatio,
    canEdit,
    canAssets,
    canVideo,
    clipEstimateLabel,
    onAction,
    onDirtyChange,
}: SceneCardProps) {
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [confirmRegenerateClip, setConfirmRegenerateClip] = useState(false);
    const [pendingAction, setPendingAction] = useState<
        'image' | 'voiceover' | 'clip' | 'delete' | null
    >(null);
    const [actionFailure, setActionFailure] = useState<string | null>(null);
    const aspectClass = previewAspectClass(aspectRatio);
    const sceneStatus = derivedSceneStatus(scene);

    const form = useZodForm({
        initial: {
            duration: scene.duration,
            voiceover: scene.voiceover,
            visual_description: scene.visualDescription,
            image_prompt: scene.imagePrompt,
            video_prompt: scene.videoPrompt,
            on_screen_text: scene.onScreenText ?? '',
            transition: scene.transition ?? 'cut',
        },
        schema: campaignSceneSchema,
    });
    useUnsavedChangesWarning(form.form.isDirty);

    const reportDirty = useEffectEvent((dirty: boolean) => onDirtyChange?.(dirty));

    useEffect(() => {
        reportDirty(form.form.isDirty);

        return () => reportDirty(false);
    }, [form.form.isDirty]);

    const finishAction = (): void => {
        setPendingAction(null);
    };

    const submit = (): void => {
        setActionFailure(null);

        form.submit(() =>
            form.form.patch(`/campaigns/${campaignUuid}/scenes/${scene.uuid}`, {
                preserveScroll: true,
                onSuccess: () => {
                    form.form.setDefaults();
                    onAction?.();
                },
                onError: (errors) => {
                    setActionFailure(errors.status ?? errors.approval ?? errors.campaign ?? null);
                },
            }),
        );
    };

    const deleteScene = (): void => {
        setPendingAction('delete');
        setActionFailure(null);

        router.delete(`/campaigns/${campaignUuid}/scenes/${scene.uuid}`, {
            preserveScroll: true,
            onSuccess: () => {
                setConfirmDelete(false);
                onAction?.();
            },
            onError: (errors) => setActionFailure(firstError(errors)),
            onHttpException: (response) => {
                setActionFailure(httpErrorCopy(response.status));

                return false;
            },
            onNetworkError: () => {
                setActionFailure(NETWORK_ERROR_COPY);

                return false;
            },
            onFinish: finishAction,
        });
    };

    const generate = (type: 'image' | 'voiceover', force: boolean): void => {
        setPendingAction(type);
        setActionFailure(null);

        router.post(
            `/campaigns/${campaignUuid}/scenes/${scene.uuid}/${type}`,
            { force },
            {
                preserveScroll: true,
                onSuccess: () => onAction?.(),
                onError: (errors) => setActionFailure(firstError(errors)),
                onHttpException: (response) => {
                    setActionFailure(httpErrorCopy(response.status));

                    return false;
                },
                onNetworkError: () => {
                    setActionFailure(NETWORK_ERROR_COPY);

                    return false;
                },
                onFinish: finishAction,
            },
        );
    };

    const regenerateClip = (): void => {
        setPendingAction('clip');
        setActionFailure(null);

        router.post(
            `/campaigns/${campaignUuid}/scenes/${scene.uuid}/video/regenerate`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setConfirmRegenerateClip(false);
                    onAction?.();
                },
                onError: (errors) => setActionFailure(firstError(errors)),
                onHttpException: (response) => {
                    setActionFailure(httpErrorCopy(response.status));

                    return false;
                },
                onNetworkError: () => {
                    setActionFailure(NETWORK_ERROR_COPY);

                    return false;
                },
                onFinish: finishAction,
            },
        );
    };

    const busy = pendingAction !== null;

    return (
        <Card>
            <CardHeader className="gap-3">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <CardTitle as="h3" className="text-base">
                        Scene {scene.sceneNumber}
                        <span className="ml-2 text-xs font-normal text-surface-500 dark:text-surface-300">
                            {scene.startTime}s–{scene.endTime}s · {scene.duration}s
                        </span>
                    </CardTitle>
                    <Tag variant={statusVariant(sceneStatus)}>
                        {sceneStatus.replaceAll('_', ' ')}
                    </Tag>
                </div>
                <div className="grid grid-cols-2 gap-2">
                    {scene.image ? (
                        <img
                            src={`/campaigns/${campaignUuid}/assets/${scene.image.uuid}`}
                            alt={`Scene ${scene.sceneNumber} storyboard`}
                            loading="lazy"
                            className={`${aspectClass} w-full rounded-lg object-cover`}
                        />
                    ) : (
                        <div
                            className={`${aspectClass} grid place-items-center rounded-lg border border-dashed border-surface-300 text-xs text-surface-500 dark:border-surface-700 dark:text-surface-300`}
                        >
                            No image yet
                        </div>
                    )}
                    {scene.video ? (
                        <video
                            src={`/campaigns/${campaignUuid}/assets/${scene.video.uuid}`}
                            controls
                            preload="metadata"
                            aria-label={`Scene ${scene.sceneNumber} generated clip`}
                            className={`${aspectClass} w-full rounded-lg bg-surface-950 object-cover`}
                        >
                            <track
                                kind="captions"
                                src={`/campaigns/${campaignUuid}/captions?scene=${scene.uuid}`}
                                label={`Scene ${scene.sceneNumber} captions`}
                                default
                            />
                        </video>
                    ) : (
                        <div
                            className={`${aspectClass} grid place-items-center rounded-lg border border-dashed border-surface-300 text-xs text-surface-500 dark:border-surface-700 dark:text-surface-300`}
                        >
                            No clip yet
                        </div>
                    )}
                </div>
            </CardHeader>
            <CardContent className="flex flex-col gap-3">
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        submit();
                    }}
                    className="flex flex-col gap-3"
                >
                    <FormErrorSummary errors={form.errors} submitAttempts={form.submitAttempts} />
                    <NumberField
                        label="Duration (seconds)"
                        name={`duration-${scene.uuid}`}
                        value={form.form.data.duration}
                        onChange={(value) => form.setField('duration', value ?? 0)}
                        onBlur={() => form.touch('duration')}
                        error={form.errors.duration}
                        min={1}
                        max={30}
                        step={1}
                        disabled={!canEdit}
                    />
                    <TextareaField
                        label="Voiceover"
                        name={`voiceover-${scene.uuid}`}
                        value={form.form.data.voiceover}
                        onChange={(value) => form.setField('voiceover', value)}
                        onBlur={() => form.touch('voiceover')}
                        error={form.errors.voiceover}
                        rows={3}
                        disabled={!canEdit}
                        maxLength={2000}
                    />
                    <TextareaField
                        label="Visual description"
                        name={`visual-${scene.uuid}`}
                        value={form.form.data.visual_description}
                        onChange={(value) => form.setField('visual_description', value)}
                        onBlur={() => form.touch('visual_description')}
                        error={form.errors.visual_description}
                        rows={2}
                        disabled={!canEdit}
                        maxLength={2000}
                    />
                    <TextareaField
                        label="Image prompt"
                        name={`image-prompt-${scene.uuid}`}
                        value={form.form.data.image_prompt}
                        onChange={(value) => form.setField('image_prompt', value)}
                        onBlur={() => form.touch('image_prompt')}
                        error={form.errors.image_prompt}
                        rows={2}
                        disabled={!canEdit}
                        maxLength={2000}
                    />
                    <TextareaField
                        label="Video prompt"
                        name={`video-prompt-${scene.uuid}`}
                        value={form.form.data.video_prompt}
                        onChange={(value) => form.setField('video_prompt', value)}
                        onBlur={() => form.touch('video_prompt')}
                        error={form.errors.video_prompt}
                        rows={2}
                        disabled={!canEdit}
                        maxLength={2000}
                    />
                    <div className="grid gap-3 sm:grid-cols-2">
                        <TextField
                            label="On-screen text"
                            name={`on-screen-${scene.uuid}`}
                            value={form.form.data.on_screen_text}
                            onChange={(value) => form.setField('on_screen_text', value)}
                            onBlur={() => form.touch('on_screen_text')}
                            error={form.errors.on_screen_text}
                            disabled={!canEdit}
                            maxLength={200}
                        />
                        <TextField
                            label="Transition"
                            name={`transition-${scene.uuid}`}
                            value={form.form.data.transition}
                            onChange={(value) => form.setField('transition', value)}
                            onBlur={() => form.touch('transition')}
                            error={form.errors.transition}
                            disabled={!canEdit}
                            maxLength={50}
                        />
                    </div>

                    {canEdit ? (
                        <div className="flex flex-wrap justify-end gap-2">
                            <Button type="submit" size="sm" disabled={form.form.processing || busy}>
                                Save scene
                            </Button>
                        </div>
                    ) : null}
                </form>

                {actionFailure !== null ? (
                    <p role="alert" className="text-sm font-medium text-aq-danger-strong">
                        {actionFailure}
                    </p>
                ) : null}

                <div className="flex flex-wrap gap-2 border-t border-surface-200 pt-3 dark:border-surface-800">
                    {canAssets ? (
                        <>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={busy}
                                aria-busy={pendingAction === 'image' || undefined}
                                onClick={() => generate('image', scene.image !== null)}
                            >
                                {pendingAction === 'image' || scene.image ? (
                                    <RefreshCw
                                        aria-hidden="true"
                                        className={`size-3.5 ${pendingAction === 'image' ? 'animate-spin motion-reduce:animate-none' : ''}`}
                                    />
                                ) : (
                                    <ImageIcon aria-hidden="true" className="size-3.5" />
                                )}
                                {scene.image ? 'Regenerate image' : 'Generate image'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={busy}
                                aria-busy={pendingAction === 'voiceover' || undefined}
                                onClick={() => generate('voiceover', scene.voiceoverAsset !== null)}
                            >
                                {pendingAction === 'voiceover' || scene.voiceoverAsset ? (
                                    <RefreshCw
                                        aria-hidden="true"
                                        className={`size-3.5 ${pendingAction === 'voiceover' ? 'animate-spin motion-reduce:animate-none' : ''}`}
                                    />
                                ) : (
                                    <Mic aria-hidden="true" className="size-3.5" />
                                )}
                                {scene.voiceoverAsset ? 'Regenerate voice' : 'Generate voice'}
                            </Button>
                        </>
                    ) : null}

                    {canVideo && scene.video ? (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={busy}
                            onClick={() => {
                                setActionFailure(null);
                                setConfirmRegenerateClip(true);
                            }}
                        >
                            <RefreshCw aria-hidden="true" className="size-3.5" />
                            Regenerate clip
                        </Button>
                    ) : null}

                    {scene.video ? (
                        <Tag variant="outline" className="self-center">
                            <Video aria-hidden="true" className="mr-1 size-3.5" />
                            Clip ready
                        </Tag>
                    ) : null}

                    {canEdit ? (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="ml-auto"
                            disabled={busy}
                            onClick={() => {
                                setActionFailure(null);
                                setConfirmDelete(true);
                            }}
                        >
                            <Trash2 aria-hidden="true" className="size-3.5" />
                            Remove
                        </Button>
                    ) : null}
                </div>
            </CardContent>

            <CrudDialog
                open={confirmRegenerateClip}
                onOpenChange={setConfirmRegenerateClip}
                title={`Regenerate scene ${scene.sceneNumber} clip?`}
                description="The current clip is deleted before the new one is requested. Kling bills a new generation."
                confirmLabel={`Regenerate clip — ${clipEstimateLabel}`}
                onConfirm={regenerateClip}
                loading={pendingAction === 'clip'}
                error={actionFailure}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    The estimate is this scene&apos;s share of the Gate 2 total. Provider billing is
                    authoritative.
                </p>
            </CrudDialog>

            <CrudDialog
                open={confirmDelete}
                onOpenChange={setConfirmDelete}
                title={`Remove scene ${scene.sceneNumber}?`}
                description="The scene and its generated assets will be removed. The campaign returns to script review."
                confirmLabel="Remove scene"
                confirmVariant="destructive"
                onConfirm={deleteScene}
                loading={pendingAction === 'delete'}
                error={actionFailure}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    This cannot be undone. You will need to approve the storyboard again.
                </p>
            </CrudDialog>
        </Card>
    );
}

import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    Clapperboard,
    Download,
    Film,
    ShieldCheck,
    Sparkles,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import CrudDialog from '@/Components/DataTable/CrudDialog';
import { UnsavedChangesDialog } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/date';
import { httpErrorCopy, NETWORK_ERROR_COPY } from '@/lib/inertia-errors';
import { useNavigationGuard } from '@/lib/leave-guard';
import CampaignStatusTag from '@/Modules/Campaigns/components/CampaignStatusTag';
import {
    useCampaignStatus,
    useRefreshCampaignStatus,
} from '@/Modules/Campaigns/hooks/useCampaignStatus';
import { campaignRetryTarget } from '@/Modules/Campaigns/recovery';
import type { CampaignScene, CampaignStatus, CampaignStudioProps } from '@/Modules/Campaigns/types';
import CampaignGenerationPanel from './components/CampaignGenerationPanel';
import CampaignCopyCard from './components/CampaignCopyCard';
import CampaignScheduleCard from './components/CampaignScheduleCard';
import NewSceneForm from './components/NewSceneForm';
import { previewAspectClass } from './components/previewAspect';
import SceneCard from './components/SceneCard';

const busyStatuses = new Set([
    'script_generating',
    'assets_generating',
    'video_generating',
    'assembling',
]);

/*
 * These sets mirror the server's state machine. The server remains the
 * authority (every action is re-checked in its handler); the UI uses them so a
 * control is never rendered for a transition the backend will reject. When the
 * ability matrix moves into the Studio props, these disappear.
 */
const editableStatuses: ReadonlySet<CampaignStatus> = new Set([
    'draft',
    'script_review',
    'script_approved',
]);

const assetStatuses: ReadonlySet<CampaignStatus> = new Set([
    'script_approved',
    'assets_generating',
    'assets_review',
    'completed',
    'failed',
]);

const videoStatuses: ReadonlySet<CampaignStatus> = new Set(['assets_review', 'completed']);

const assemblyStatuses: ReadonlySet<CampaignStatus> = new Set([
    'completed',
    'video_generation_pending',
    'assembly_pending',
    'failed',
]);

const regenerableStatuses: ReadonlySet<CampaignStatus> = new Set([
    'draft',
    'script_review',
    'script_approved',
    'assets_review',
    'completed',
    'failed',
]);

const money = (minor: number): string =>
    new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(minor / 100);

export default function CampaignStudio({
    campaign,
    scenes,
    assets,
    tasks,
    estimate,
    can,
}: CampaignStudioProps) {
    const [confirmVideo, setConfirmVideo] = useState(false);
    const [confirmPublish, setConfirmPublish] = useState(false);
    const [confirmRegenerateScript, setConfirmRegenerateScript] = useState(false);
    const [pendingAction, setPendingAction] = useState<string | null>(null);
    const [actionFailure, setActionFailure] = useState<string | null>(null);
    const [dialogError, setDialogError] = useState<string | null>(null);
    const [dirtyKeys, setDirtyKeys] = useState<ReadonlySet<string>>(() => new Set());
    const page = usePage<{ errors?: Record<string, string> }>();
    const live = useCampaignStatus(campaign.uuid, campaign.status);
    const refreshStatus = useRefreshCampaignStatus(campaign.uuid);
    const busy = busyStatuses.has(campaign.status) || busyStatuses.has(live.status);
    const guard = useNavigationGuard(dirtyKeys.size > 0);

    const reportDirty = (key: string, dirty: boolean): void => {
        setDirtyKeys((current) => {
            if (current.has(key) === dirty) {
                return current;
            }

            const next = new Set(current);

            if (dirty) {
                next.add(key);
            } else {
                next.delete(key);
            }

            return next;
        });
    };

    useEffect(() => {
        if (pendingAction !== null || live.status === campaign.status) {
            return;
        }

        router.reload({ only: ['campaign', 'scenes', 'assets', 'tasks', 'estimate'] });
    }, [live.status, campaign.status, pendingAction]);

    const approved = campaign.approvedScriptVersion === campaign.scriptVersion;
    const allAssetsReady =
        scenes.length > 0 &&
        scenes.every((scene) => scene.image !== null && scene.voiceoverAsset !== null);
    const allVideosReady = scenes.length > 0 && scenes.every((scene) => scene.video !== null);
    const finalVideo = assets.find((asset) => asset.type === 'final_video') ?? null;
    const thumbnail = assets.find((asset) => asset.type === 'thumbnail') ?? null;
    const finalVideoAspectClass = previewAspectClass(campaign.aspectRatio);

    const editable = can.edit && editableStatuses.has(campaign.status);
    const canGenerateAssets = can.assets && approved && assetStatuses.has(campaign.status);
    const canRegenerateScript = can.assets && !busy && regenerableStatuses.has(campaign.status);
    const canRegenerateClip = can.video && approved && videoStatuses.has(campaign.status);
    const canAssembleNow = can.assemble && allVideosReady && assemblyStatuses.has(campaign.status);
    const canConfirmVideo =
        can.video &&
        approved &&
        allAssetsReady &&
        (campaign.status === 'assets_review' || (campaign.status === 'failed' && !allVideosReady));
    const retryTarget = campaignRetryTarget(campaign, scenes);
    const actionError =
        actionFailure ??
        page.props.errors?.status ??
        page.props.errors?.approval ??
        page.props.errors?.quota ??
        page.props.errors?.campaign ??
        page.props.errors?.error ??
        null;

    const clipEstimateLabel = (scene: CampaignScene): string =>
        estimate.total_seconds > 0
            ? money(
                  Math.round(
                      (estimate.estimated_cost_minor * scene.duration) / estimate.total_seconds,
                  ),
              )
            : money(0);

    const firstError = (errors: Record<string, string>): string =>
        Object.values(errors)[0] ?? 'The action could not be completed. Try again.';

    const beginAction = (action: string): void => {
        setPendingAction(action);
        setActionFailure(null);
        setDialogError(null);
    };

    const finishAction = (): void => {
        setPendingAction(null);
        refreshStatus();
    };

    const httpFailure = (response: { status: number }): false => {
        setActionFailure(httpErrorCopy(response.status));

        return false;
    };

    const networkFailure = (): false => {
        setActionFailure(NETWORK_ERROR_COPY);

        return false;
    };

    const dialogHttpFailure = (response: { status: number }): false => {
        const message = httpErrorCopy(response.status);
        setDialogError(message);
        setActionFailure(message);

        return false;
    };

    const dialogNetworkFailure = (): false => {
        setDialogError(NETWORK_ERROR_COPY);
        setActionFailure(NETWORK_ERROR_COPY);

        return false;
    };

    const approve = (): void => {
        beginAction('approve');
        router.post(
            `/campaigns/${campaign.uuid}/approve`,
            { confirm: 1 },
            {
                preserveScroll: true,
                onFinish: finishAction,
                onHttpException: httpFailure,
                onNetworkError: networkFailure,
            },
        );
    };

    const generateAssets = (): void => {
        beginAction('assets');
        router.post(
            `/campaigns/${campaign.uuid}/assets/generate`,
            { force: false },
            {
                preserveScroll: true,
                onFinish: finishAction,
                onHttpException: httpFailure,
                onNetworkError: networkFailure,
            },
        );
    };

    const regenerateScript = (): void => {
        beginAction('script');
        router.post(
            `/campaigns/${campaign.uuid}/script/regenerate`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => setConfirmRegenerateScript(false),
                onError: (errors) => setDialogError(firstError(errors)),
                onFinish: finishAction,
                onHttpException: dialogHttpFailure,
                onNetworkError: dialogNetworkFailure,
            },
        );
    };

    const submitVideo = (): void => {
        beginAction('video');
        router.post(
            `/campaigns/${campaign.uuid}/video/generate`,
            { confirm: 1, expected_hash: estimate.hash },
            {
                preserveScroll: true,
                onSuccess: () => setConfirmVideo(false),
                onError: (errors) => setDialogError(firstError(errors)),
                onFinish: finishAction,
                onHttpException: dialogHttpFailure,
                onNetworkError: dialogNetworkFailure,
            },
        );
    };

    const assemble = (): void => {
        beginAction('assemble');
        router.post(
            `/campaigns/${campaign.uuid}/assemble`,
            {},
            {
                preserveScroll: true,
                onFinish: finishAction,
                onHttpException: httpFailure,
                onNetworkError: networkFailure,
            },
        );
    };

    const publish = (): void => {
        beginAction('publish');
        router.post(
            `/campaigns/${campaign.uuid}/publish`,
            { confirm: 1 },
            {
                preserveScroll: true,
                onSuccess: () => setConfirmPublish(false),
                onError: (errors) => setDialogError(firstError(errors)),
                onFinish: finishAction,
                onHttpException: dialogHttpFailure,
                onNetworkError: dialogNetworkFailure,
            },
        );
    };

    const move = (index: number, direction: -1 | 1): void => {
        const order = scenes.map((scene) => scene.uuid);
        const target = index + direction;

        if (target < 0 || target >= order.length) {
            return;
        }

        [order[index], order[target]] = [order[target], order[index]];
        beginAction('reorder');
        router.post(
            `/campaigns/${campaign.uuid}/scenes/reorder`,
            { uuids: order },
            {
                preserveScroll: true,
                onFinish: finishAction,
                onHttpException: httpFailure,
                onNetworkError: networkFailure,
            },
        );
    };

    const generateSceneAsset = (sceneUuid: string, type: 'image' | 'voiceover'): void => {
        beginAction('asset');
        router.post(
            `/campaigns/${campaign.uuid}/scenes/${sceneUuid}/${type}`,
            { force: false },
            {
                preserveScroll: true,
                onFinish: finishAction,
                onHttpException: httpFailure,
                onNetworkError: networkFailure,
            },
        );
    };

    const retryFailedStep = (): void => {
        if (retryTarget === null) {
            return;
        }

        switch (retryTarget.kind) {
            case 'asset':
                generateSceneAsset(retryTarget.sceneUuid, retryTarget.type);
                return;
            case 'video':
                setActionFailure(null);
                setDialogError(null);
                setConfirmVideo(true);
                return;
            case 'assembly':
                assemble();
                return;
            case 'script':
                setActionFailure(null);
                setDialogError(null);
                setConfirmRegenerateScript(true);
                return;
        }
    };

    return (
        <AppLayout
            title={campaign.topic}
            subtitle="Script review → Gate 1 → assets → Gate 2 → video assembly."
            actions={
                <div className="flex flex-wrap gap-2">
                    <Button
                        render={<Link href="/campaigns" />}
                        nativeButton={false}
                        variant="outline"
                        size="header"
                    >
                        <ArrowLeft aria-hidden="true" className="size-4" />
                        Campaigns
                    </Button>
                    {finalVideo !== null ? (
                        <Button
                            render={<a href={`/campaigns/${campaign.uuid}/download`} />}
                            nativeButton={false}
                            size="header"
                        >
                            <Download aria-hidden="true" className="size-4" />
                            Download final video
                        </Button>
                    ) : null}
                </div>
            }
        >
            <Head title={`${campaign.topic} · Campaign`} />

            <div className="flex flex-col gap-6">
                {actionError !== null ? (
                    <p
                        role="alert"
                        className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                    >
                        {actionError}
                    </p>
                ) : null}

                <Card>
                    <CardHeader className="gap-3">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <CardTitle className="flex flex-wrap items-center gap-2">
                                    {campaign.topic}
                                    <span role="status" aria-live="polite">
                                        <CampaignStatusTag status={campaign.status} />
                                    </span>
                                </CardTitle>
                                <CardDescription className="mt-1">
                                    {campaign.brief ?? 'No brief recorded.'}
                                </CardDescription>
                            </div>
                            <div className="flex flex-wrap gap-2 text-xs text-surface-500 dark:text-surface-300">
                                <Tag variant="outline">v{campaign.scriptVersion}</Tag>
                                {campaign.funnelStage ? (
                                    <Tag variant="outline">{campaign.funnelStage}</Tag>
                                ) : null}
                                {campaign.platform ? (
                                    <Tag variant="outline">{campaign.platform}</Tag>
                                ) : null}
                                {campaign.aspectRatio ? (
                                    <Tag variant="outline">{campaign.aspectRatio}</Tag>
                                ) : null}
                            </div>
                        </div>

                        {campaign.qualityWarning ? (
                            <p
                                role="alert"
                                className="rounded-lg border border-aq-warning/40 bg-aq-warning/10 px-3 py-2 text-sm text-aq-warning-strong"
                            >
                                {campaign.qualityWarningMessage ??
                                    'The quality loop flagged this draft for review.'}
                            </p>
                        ) : null}

                        <div className="flex flex-wrap items-center gap-2">
                            {can.approve && campaign.status === 'script_review' ? (
                                <Button
                                    type="button"
                                    onClick={approve}
                                    disabled={pendingAction !== null}
                                >
                                    <ShieldCheck aria-hidden="true" className="size-4" />
                                    Approve script & storyboard
                                </Button>
                            ) : null}

                            {approved ? (
                                <Tag variant="success" className="self-center">
                                    <CheckCircle2 aria-hidden="true" className="mr-1 size-3.5" />
                                    Script approved for v{campaign.approvedScriptVersion}
                                </Tag>
                            ) : (
                                <Tag variant="warning" className="self-center">
                                    Approval required before any paid asset
                                </Tag>
                            )}

                            {canGenerateAssets && scenes.length > 0 ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={generateAssets}
                                    disabled={pendingAction !== null}
                                >
                                    <Sparkles aria-hidden="true" className="size-4" />
                                    Generate all scene images & voiceovers
                                </Button>
                            ) : null}

                            {canRegenerateScript ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={pendingAction !== null}
                                    onClick={() => {
                                        setActionFailure(null);
                                        setDialogError(null);
                                        setConfirmRegenerateScript(true);
                                    }}
                                >
                                    Regenerate script
                                </Button>
                            ) : null}
                        </div>
                    </CardHeader>
                </Card>

                <CampaignCopyCard
                    campaign={campaign}
                    canEdit={can.edit}
                    onDirtyChange={(dirty) => reportDirty('copy', dirty)}
                />

                <CampaignScheduleCard
                    campaign={campaign}
                    canEdit={can.edit}
                    canPublish={can.publish}
                    onDirtyChange={(dirty) => reportDirty('schedule', dirty)}
                />

                <CampaignGenerationPanel
                    status={campaign.status}
                    scenes={scenes}
                    tasks={tasks}
                    retryTarget={retryTarget}
                    pending={pendingAction !== null}
                    onRetry={retryFailedStep}
                />

                <section className="flex flex-col gap-3">
                    <div className="flex flex-wrap items-end justify-between gap-2">
                        <div>
                            <h2 className="text-lg font-semibold text-surface-900 dark:text-surface-0">
                                1. Script & storyboard
                            </h2>
                            <p className="text-sm text-surface-500 dark:text-surface-300">
                                One contiguous timeline. Editing any row bumps the script version
                                and closes Gate 1.
                            </p>
                        </div>
                        {campaign.approvedAt ? (
                            <p className="text-xs text-surface-500 dark:text-surface-300">
                                Approved {formatDateTime(campaign.approvedAt)}
                            </p>
                        ) : null}
                    </div>

                    {scenes.length === 0 ? (
                        <Card>
                            <CardContent className="py-8 text-sm text-surface-500 dark:text-surface-300">
                                No storyboard yet. Choose a reel/story format and run the script
                                generation, or add the first scene below.
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="grid gap-4 xl:grid-cols-2">
                            {scenes.map((scene, index) => (
                                <div key={scene.uuid} className="flex flex-col gap-2">
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-xs font-medium uppercase tracking-wide text-surface-500 dark:text-surface-300">
                                            Scene {index + 1} of {scenes.length}
                                        </span>
                                        {editable ? (
                                            <div className="flex gap-1">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    aria-label={`Move scene ${index + 1} up`}
                                                    disabled={index === 0 || pendingAction !== null}
                                                    onClick={() => move(index, -1)}
                                                >
                                                    Up
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    aria-label={`Move scene ${index + 1} down`}
                                                    disabled={
                                                        index === scenes.length - 1 ||
                                                        pendingAction !== null
                                                    }
                                                    onClick={() => move(index, 1)}
                                                >
                                                    Down
                                                </Button>
                                            </div>
                                        ) : null}
                                    </div>
                                    <SceneCard
                                        campaignUuid={campaign.uuid}
                                        scene={scene}
                                        aspectRatio={campaign.aspectRatio}
                                        canEdit={editable}
                                        canAssets={canGenerateAssets}
                                        canVideo={canRegenerateClip}
                                        clipEstimateLabel={clipEstimateLabel(scene)}
                                        onAction={refreshStatus}
                                        onDirtyChange={(dirty) =>
                                            reportDirty(`scene-${scene.uuid}`, dirty)
                                        }
                                    />
                                </div>
                            ))}
                        </div>
                    )}

                    <NewSceneForm
                        campaignUuid={campaign.uuid}
                        canEdit={editable}
                        onDirtyChange={(dirty) => reportDirty('new-scene', dirty)}
                    />
                </section>

                <section className="flex flex-col gap-3">
                    <div>
                        <h2 className="text-lg font-semibold text-surface-900 dark:text-surface-0">
                            2. Gate 2 — video generation
                        </h2>
                        <p className="text-sm text-surface-500 dark:text-surface-300">
                            Kling is only called after this confirmation. The hash binds the
                            approval to this exact scene set.
                        </p>
                    </div>

                    <Card>
                        <CardHeader>
                            <CardTitle as="h3" className="text-base">
                                Estimated video generation
                            </CardTitle>
                            <CardDescription>
                                {estimate.scene_count} scenes · {estimate.total_seconds}s total ·{' '}
                                {estimate.model} · {estimate.resolution}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p className="text-2xl font-semibold tabular-nums text-surface-900 dark:text-surface-0">
                                    {money(estimate.estimated_cost_minor)}
                                </p>
                                <p className="text-xs text-surface-500 dark:text-surface-300">
                                    Estimate from the configured per-second rate. Provider billing
                                    is authoritative.
                                </p>
                            </div>

                            {canConfirmVideo ? (
                                <Button
                                    type="button"
                                    disabled={pendingAction !== null}
                                    onClick={() => {
                                        setActionFailure(null);
                                        setDialogError(null);
                                        setConfirmVideo(true);
                                    }}
                                >
                                    <Clapperboard aria-hidden="true" className="size-4" />
                                    {campaign.status === 'failed'
                                        ? 'Retry missing clips'
                                        : 'Generate Video Clips'}
                                </Button>
                            ) : null}

                            {allVideosReady ? (
                                <Tag variant="success">
                                    <Film aria-hidden="true" className="mr-1 size-3.5" />
                                    All scene clips ready
                                </Tag>
                            ) : null}
                        </CardContent>
                    </Card>
                </section>

                <section className="flex flex-col gap-3">
                    <div>
                        <h2 className="text-lg font-semibold text-surface-900 dark:text-surface-0">
                            3. Assembly & final preview
                        </h2>
                        <p className="text-sm text-surface-500 dark:text-surface-300">
                            FFmpeg normalises every clip, syncs the voiceover, burns the SRT and
                            exports the final MP4 plus a thumbnail.
                        </p>
                    </div>

                    <Card>
                        <CardContent className="flex flex-wrap items-center justify-between gap-3 py-5">
                            <div className="text-sm text-surface-600 dark:text-surface-300">
                                <p>
                                    Status: <strong>{campaign.status.replaceAll('_', ' ')}</strong>
                                </p>
                                {finalVideo !== null ? (
                                    <p className="mt-1 text-xs">
                                        Final MP4 stored{' '}
                                        {Math.round(finalVideo.bytes / 1024 / 1024)} MB.
                                        {thumbnail !== null ? ' Thumbnail generated.' : null}
                                    </p>
                                ) : (
                                    <p className="mt-1 text-xs">
                                        The final video appears here after every scene has a clip
                                        and assembly finishes.
                                    </p>
                                )}
                            </div>

                            <div className="flex flex-wrap gap-2">
                                {canAssembleNow ? (
                                    <Button
                                        type="button"
                                        onClick={assemble}
                                        variant="outline"
                                        disabled={pendingAction !== null}
                                    >
                                        {campaign.status === 'completed'
                                            ? 'Rebuild video'
                                            : campaign.status === 'failed'
                                              ? 'Retry assembly'
                                              : 'Assemble final video'}
                                    </Button>
                                ) : null}

                                {can.publish && approved && campaign.status === 'completed' ? (
                                    <Button
                                        type="button"
                                        disabled={pendingAction !== null}
                                        onClick={() => {
                                            setActionFailure(null);
                                            setDialogError(null);
                                            setConfirmPublish(true);
                                        }}
                                    >
                                        Publish campaign
                                    </Button>
                                ) : null}
                            </div>
                        </CardContent>

                        {finalVideo !== null ? (
                            <CardContent className="pt-0">
                                <video
                                    src={`/campaigns/${campaign.uuid}/download`}
                                    controls
                                    preload="metadata"
                                    aria-label="Final campaign video"
                                    poster={
                                        thumbnail === null
                                            ? undefined
                                            : `/campaigns/${campaign.uuid}/assets/${thumbnail.uuid}`
                                    }
                                    className={`${finalVideoAspectClass} ${campaign.aspectRatio === '16:9' ? 'w-full' : 'mx-auto w-full max-w-md'} rounded-xl bg-surface-950`}
                                >
                                    <track
                                        kind="captions"
                                        src={`/campaigns/${campaign.uuid}/captions`}
                                        label="Campaign captions"
                                        default
                                    />
                                </video>
                                <p className="mt-2 text-xs text-surface-500 dark:text-surface-300">
                                    Captions are burned into the exported video and available as a
                                    track here.
                                </p>
                            </CardContent>
                        ) : null}
                    </Card>
                </section>
            </div>

            <CrudDialog
                open={confirmRegenerateScript}
                onOpenChange={setConfirmRegenerateScript}
                title="Regenerate the script?"
                description="The current storyboard is replaced and every scene image, voiceover and clip is deleted. Both approvals are revoked."
                confirmLabel="Regenerate script"
                confirmVariant="destructive"
                onConfirm={regenerateScript}
                loading={pendingAction === 'script'}
                error={dialogError}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    The AI writes a new script and storyboard from the same brief. This cannot be
                    undone, and the generated media is billed again.
                </p>
            </CrudDialog>

            <CrudDialog
                open={confirmVideo}
                onOpenChange={setConfirmVideo}
                title="Generate video clips?"
                description="This is the expensive step. Kling will be called once per scene."
                confirmLabel={
                    campaign.status === 'failed'
                        ? `Retry missing clips — up to ${money(estimate.estimated_cost_minor)}`
                        : `Generate ${estimate.scene_count} clips — ${money(estimate.estimated_cost_minor)}`
                }
                onConfirm={submitVideo}
                confirmDisabled={!allAssetsReady}
                loading={pendingAction === 'video'}
                error={dialogError}
            >
                <div className="flex flex-col gap-2 text-sm text-surface-600 dark:text-surface-300">
                    <p>
                        Model <strong>{estimate.model}</strong>, resolution{' '}
                        <strong>{estimate.resolution}</strong>, total{' '}
                        <strong>{estimate.total_seconds}s</strong>.
                    </p>
                    <p>
                        Every scene must already have an approved image and voiceover. Existing
                        clips are never re-billed automatically.
                    </p>
                    {campaign.status === 'failed' ? (
                        <p>
                            Only scenes without a clip are submitted. The estimate covers the full
                            scene set, so the final charge is lower.
                        </p>
                    ) : null}
                    {!allAssetsReady ? (
                        <p role="alert" className="text-aq-danger-strong">
                            Some scenes are missing an image or voiceover. Generate those assets
                            first.
                        </p>
                    ) : null}
                </div>
            </CrudDialog>

            <CrudDialog
                open={confirmPublish}
                onOpenChange={setConfirmPublish}
                title="Publish campaign?"
                description="This records the campaign as published. Launching the ad in Meta Ads Manager is still a manual step."
                confirmLabel="Publish campaign"
                onConfirm={publish}
                loading={pendingAction === 'publish'}
                error={dialogError}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    The approved script is v{campaign.approvedScriptVersion}. Publishing does not
                    invalidate the approval.
                </p>
            </CrudDialog>

            <UnsavedChangesDialog guard={guard} />
        </AppLayout>
    );
}

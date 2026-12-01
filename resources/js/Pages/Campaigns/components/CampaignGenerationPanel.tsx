import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import type { CampaignStatus, CampaignScene, CampaignTask } from '@/Modules/Campaigns/types';
import type { CampaignRetry } from '@/Modules/Campaigns/recovery';
import { humanize } from '@/lib/utils';

type CampaignGenerationPanelProps = {
    status: CampaignStatus;
    scenes: CampaignScene[];
    tasks: CampaignTask[];
    retryTarget: CampaignRetry;
    pending: boolean;
    onRetry: () => void;
};

const inFlightStatuses: ReadonlySet<CampaignStatus> = new Set([
    'script_generating',
    'assets_generating',
    'video_generation_pending',
    'video_generating',
    'assembly_pending',
    'assembling',
]);

const retryLabel = (target: NonNullable<CampaignRetry>): string => {
    switch (target.kind) {
        case 'asset':
            return `Retry ${target.type}`;
        case 'video':
            return 'Retry missing clips';
        case 'assembly':
            return 'Retry assembly';
        case 'script':
            return 'Review script regeneration';
    }
};

const missingAsset = (scene: CampaignScene): string => {
    if (scene.image === null) {
        return 'image';
    }

    if (scene.voiceoverAsset === null) {
        return 'voiceover';
    }

    if (scene.video === null) {
        return 'clip';
    }

    return 'generation';
};

export default function CampaignGenerationPanel({
    status,
    scenes,
    tasks,
    retryTarget,
    pending,
    onRetry,
}: CampaignGenerationPanelProps) {
    const activeTasks = tasks.filter((task) => task.status !== 'succeeded');
    const failedScenes = scenes.filter((scene) => scene.status === 'failed');
    const taskSceneIds = new Set(
        tasks.map((task) => task.sceneUuid).filter((uuid) => uuid !== null),
    );
    const failedScenesWithoutTask = failedScenes.filter((scene) => !taskSceneIds.has(scene.uuid));
    const inFlight = inFlightStatuses.has(status);

    if (
        !inFlight &&
        activeTasks.length === 0 &&
        failedScenes.length === 0 &&
        retryTarget === null
    ) {
        return null;
    }

    return (
        <Card>
            <CardHeader className="gap-1">
                <CardTitle className="text-base">Generation</CardTitle>
                <CardDescription>
                    Live progress from the queue. Provider error text stays in the server log.
                </CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-3">
                <div role="status" aria-live="polite" className="flex flex-col gap-3">
                    {activeTasks.map((task) => {
                        const scene = scenes.find((candidate) => candidate.uuid === task.sceneUuid);
                        const label = `${scene === undefined ? 'Campaign' : `Scene ${scene.sceneNumber}`} · ${humanize(task.type)}`;

                        return (
                            <div key={task.uuid} className="flex flex-col gap-1.5">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="text-sm font-medium text-surface-900 dark:text-surface-0">
                                        {label}
                                    </span>
                                    <div className="flex items-center gap-2">
                                        {task.attempts > 0 ? (
                                            <span className="text-xs text-surface-500 dark:text-surface-300">
                                                attempt {task.attempts}
                                            </span>
                                        ) : null}
                                        <Tag
                                            variant={
                                                task.status === 'failed'
                                                    ? 'destructive'
                                                    : task.status === 'succeeded'
                                                      ? 'success'
                                                      : 'warning'
                                            }
                                        >
                                            {humanize(task.status)}
                                        </Tag>
                                    </div>
                                </div>
                                <div
                                    role="progressbar"
                                    aria-label={`${label} progress`}
                                    aria-valuenow={task.progress}
                                    aria-valuemin={0}
                                    aria-valuemax={100}
                                    className="h-1.5 overflow-hidden rounded-full bg-surface-200 dark:bg-surface-800"
                                >
                                    <div
                                        className="h-full rounded-full bg-aq-accent transition-[width] duration-300 motion-reduce:transition-none"
                                        style={{
                                            width: `${Math.min(100, Math.max(0, task.progress))}%`,
                                        }}
                                    />
                                </div>
                                {task.status === 'failed' ? (
                                    <p className="text-xs font-medium text-aq-danger-strong">
                                        The provider call failed. Retry the failed step; completed
                                        work is kept.
                                    </p>
                                ) : null}
                            </div>
                        );
                    })}

                    {failedScenesWithoutTask.map((scene) => (
                        <div key={scene.uuid} className="flex flex-col gap-1">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="text-sm font-medium text-surface-900 dark:text-surface-0">
                                    Scene {scene.sceneNumber} · {missingAsset(scene)}
                                </span>
                                <Tag variant="destructive">Failed</Tag>
                            </div>
                            <p className="text-xs font-medium text-aq-danger-strong">
                                The generation call failed. Retry the missing step; the rest of the
                                storyboard is kept.
                            </p>
                        </div>
                    ))}

                    {activeTasks.length === 0 &&
                    failedScenesWithoutTask.length === 0 &&
                    inFlight ? (
                        <p className="text-sm text-surface-600 dark:text-surface-300">
                            Waiting for a worker to pick up the next step…
                        </p>
                    ) : null}
                </div>

                {retryTarget !== null ? (
                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-surface-200 pt-3 dark:border-surface-800">
                        <p className="text-xs text-surface-500 dark:text-surface-300">
                            A retry reruns only the failed step; completed work is not billed again.
                        </p>
                        <Button type="button" size="sm" onClick={onRetry} disabled={pending}>
                            {retryLabel(retryTarget)}
                        </Button>
                    </div>
                ) : null}
            </CardContent>
        </Card>
    );
}

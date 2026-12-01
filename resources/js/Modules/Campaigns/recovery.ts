import type { CampaignRow, CampaignScene } from './types';

export type CampaignRetry =
    | { kind: 'asset'; sceneUuid: string; type: 'image' | 'voiceover' }
    | { kind: 'video' }
    | { kind: 'assembly' }
    | { kind: 'script' }
    | null;

const allAssetsReady = (scenes: CampaignScene[]): boolean =>
    scenes.length > 0 &&
    scenes.every((scene) => scene.image !== null && scene.voiceoverAsset !== null);

const allVideosReady = (scenes: CampaignScene[]): boolean =>
    scenes.length > 0 && scenes.every((scene) => scene.video !== null);

const assetRetry = (scene: CampaignScene): CampaignRetry => {
    if (scene.image === null) {
        return { kind: 'asset', sceneUuid: scene.uuid, type: 'image' };
    }

    if (scene.voiceoverAsset === null) {
        return { kind: 'asset', sceneUuid: scene.uuid, type: 'voiceover' };
    }

    if (scene.video === null) {
        return { kind: 'video' };
    }

    return null;
};

/**
 * The one recovery action worth offering, chosen from what is actually
 * missing — not from the last status string. Asset jobs keep the campaign in
 * `assets_generating` so the failed scene can be retried in place; a failed
 * campaign is recovered at the furthest complete stage (assembly → missing
 * clips → assets → a fresh script).
 */
export const campaignRetryTarget = (
    campaign: Pick<CampaignRow, 'status'>,
    scenes: CampaignScene[],
): CampaignRetry => {
    const failedScene = scenes.find((scene) => scene.status === 'failed') ?? null;

    if (campaign.status !== 'failed') {
        return failedScene === null ? null : assetRetry(failedScene);
    }

    if (allVideosReady(scenes)) {
        return { kind: 'assembly' };
    }

    if (failedScene !== null) {
        const retry = assetRetry(failedScene);

        if (retry?.kind === 'asset') {
            return retry;
        }
    }

    if (allAssetsReady(scenes)) {
        return { kind: 'video' };
    }

    return { kind: 'script' };
};

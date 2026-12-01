import type { CampaignScene } from '@/Modules/Campaigns/types';

/**
 * The row's status column is the last asset job that wrote it, so deleting an
 * asset (an edit invalidates the prompt, or the narration changes) leaves a
 * stale label behind. The badge is derived from what the scene actually has;
 * `failed` is the one server state that must survive, because it carries the
 * retry signal.
 */
export const derivedSceneStatus = (scene: CampaignScene): string => {
    if (scene.status === 'failed') {
        return 'failed';
    }

    if (scene.video !== null) {
        return 'video_ready';
    }

    if (scene.image !== null && scene.voiceoverAsset !== null) {
        return 'assets_ready';
    }

    if (scene.image !== null) {
        return 'image_ready';
    }

    if (scene.voiceoverAsset !== null) {
        return 'voiceover_ready';
    }

    return 'pending';
};

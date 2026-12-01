import { describe, expect, it } from 'vitest';
import type { CampaignAsset, CampaignScene } from '@/Modules/Campaigns/types';
import { derivedSceneStatus } from './sceneStatus';

const asset = (type: CampaignAsset['type']): CampaignAsset => ({
    uuid: `asset-${type}`,
    type,
    status: 'ready',
    mime: null,
    bytes: 1,
    durationMs: null,
    createdAt: null,
});

const scene = (overrides: Partial<CampaignScene> = {}): CampaignScene => ({
    uuid: '0192f0c0-0000-7000-8000-000000000001',
    campaignUuid: '0192f0c0-0000-7000-8000-000000000099',
    sceneNumber: 1,
    startTime: 0,
    endTime: 5,
    duration: 5,
    voiceover: 'A storm just hit your roof.',
    visualDescription: 'A damaged roof.',
    imagePrompt: 'A damaged roof.',
    videoPrompt: 'Slow push-in.',
    onScreenText: null,
    transition: 'cut',
    status: 'pending',
    image: null,
    voiceoverAsset: null,
    video: null,
    ...overrides,
});

describe('derived scene status', () => {
    it('reports the assets the scene actually has', () => {
        expect(derivedSceneStatus(scene())).toBe('pending');
        expect(derivedSceneStatus(scene({ image: asset('image') }))).toBe('image_ready');
        expect(
            derivedSceneStatus(
                scene({ image: asset('image'), voiceoverAsset: asset('voiceover') }),
            ),
        ).toBe('assets_ready');
        expect(derivedSceneStatus(scene({ video: asset('video') }))).toBe('video_ready');
    });

    it('does not trust a stale video_ready after the clip was invalidated', () => {
        expect(
            derivedSceneStatus(
                scene({
                    status: 'video_ready',
                    image: asset('image'),
                    voiceoverAsset: asset('voiceover'),
                    video: null,
                }),
            ),
        ).toBe('assets_ready');
    });

    it('keeps a server failure visible for the retry path', () => {
        expect(derivedSceneStatus(scene({ status: 'failed', image: asset('image') }))).toBe(
            'failed',
        );
    });
});

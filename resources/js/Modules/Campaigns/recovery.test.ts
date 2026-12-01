import { describe, expect, it } from 'vitest';
import type { CampaignAsset, CampaignScene } from './types';
import { campaignRetryTarget } from './recovery';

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
    uuid: 'scene-1',
    campaignUuid: 'campaign',
    sceneNumber: 1,
    startTime: 0,
    endTime: 5,
    duration: 5,
    voiceover: 'Spoken line.',
    visualDescription: 'Visual.',
    imagePrompt: 'Image.',
    videoPrompt: 'Video.',
    onScreenText: null,
    transition: 'cut',
    status: 'pending',
    image: null,
    voiceoverAsset: null,
    video: null,
    ...overrides,
});

describe('campaign retry target', () => {
    it('retries the missing asset of a failed scene while generation continues', () => {
        expect(
            campaignRetryTarget({ status: 'assets_generating' }, [
                scene({ status: 'failed', image: null }),
            ]),
        ).toEqual({ kind: 'asset', sceneUuid: 'scene-1', type: 'image' });

        expect(
            campaignRetryTarget({ status: 'assets_generating' }, [
                scene({ status: 'failed', image: asset('image') }),
            ]),
        ).toEqual({ kind: 'asset', sceneUuid: 'scene-1', type: 'voiceover' });
    });

    it('retries missing clips when every asset is ready', () => {
        expect(
            campaignRetryTarget({ status: 'failed' }, [
                scene({
                    image: asset('image'),
                    voiceoverAsset: asset('voiceover'),
                    video: null,
                }),
            ]),
        ).toEqual({ kind: 'video' });
    });

    it('retries assembly when every clip is ready', () => {
        expect(
            campaignRetryTarget({ status: 'failed' }, [
                scene({
                    image: asset('image'),
                    voiceoverAsset: asset('voiceover'),
                    video: asset('video'),
                }),
            ]),
        ).toEqual({ kind: 'assembly' });
    });

    it('falls back to a fresh script when there is no storyboard to recover', () => {
        expect(campaignRetryTarget({ status: 'failed' }, [])).toEqual({ kind: 'script' });
    });

    it('offers nothing on a healthy campaign', () => {
        expect(campaignRetryTarget({ status: 'assets_review' }, [scene()])).toBeNull();
    });
});

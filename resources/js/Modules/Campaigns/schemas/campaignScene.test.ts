import { describe, expect, it } from 'vitest';
import { campaignSceneSchema, type CampaignSceneForm } from './campaignScene';

const scene = (overrides: Partial<CampaignSceneForm> = {}): CampaignSceneForm => ({
    duration: 5,
    voiceover: 'A storm just hit your roof.',
    visual_description: 'A damaged roof.',
    image_prompt: 'A damaged roof after hail.',
    video_prompt: 'Slow push-in.',
    on_screen_text: '',
    transition: 'cut',
    ...overrides,
});

describe('campaign scene schema', () => {
    it('accepts the server contract', () => {
        expect(campaignSceneSchema.safeParse(scene()).success).toBe(true);
        expect(campaignSceneSchema.safeParse(scene({ duration: 1 })).success).toBe(true);
        expect(campaignSceneSchema.safeParse(scene({ duration: 30 })).success).toBe(true);
    });

    it('rejects a duration the server would reject', () => {
        expect(campaignSceneSchema.safeParse(scene({ duration: 0 })).success).toBe(false);
        expect(campaignSceneSchema.safeParse(scene({ duration: 31 })).success).toBe(false);
        expect(campaignSceneSchema.safeParse(scene({ duration: 2.5 })).success).toBe(false);
    });

    it('requires every prompt the provider needs', () => {
        expect(campaignSceneSchema.safeParse(scene({ voiceover: '' })).success).toBe(false);
        expect(campaignSceneSchema.safeParse(scene({ image_prompt: '' })).success).toBe(false);
        expect(campaignSceneSchema.safeParse(scene({ video_prompt: '' })).success).toBe(false);
    });
});

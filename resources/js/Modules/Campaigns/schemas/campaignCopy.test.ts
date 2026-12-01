import { describe, expect, it } from 'vitest';
import { campaignCopySchema, type CampaignCopyForm } from './campaignCopy';

const copy = (overrides: Partial<CampaignCopyForm> = {}): CampaignCopyForm => ({
    headline: 'Storm damage? Get a free inspection.',
    primary_text: 'We handle the claim and the repair.',
    description: 'Free inspection for Houston homeowners.',
    call_to_action: 'GET_QUOTE',
    hashtags: ['#stormdamage'],
    lead_form_questions: ['What is your timeline?'],
    ...overrides,
});

describe('campaign copy schema', () => {
    it('accepts the backend contract', () => {
        expect(campaignCopySchema.safeParse(copy()).success).toBe(true);
    });

    it('requires the fields the backend requires', () => {
        expect(campaignCopySchema.safeParse(copy({ headline: '' })).success).toBe(false);
        expect(campaignCopySchema.safeParse(copy({ primary_text: '' })).success).toBe(false);
        expect(campaignCopySchema.safeParse(copy({ call_to_action: '' })).success).toBe(false);
    });

    it('bounds the description and the tag lists', () => {
        expect(campaignCopySchema.safeParse(copy({ description: 'x'.repeat(501) })).success).toBe(
            false,
        );
        expect(
            campaignCopySchema.safeParse(
                copy({ hashtags: Array.from({ length: 21 }, (_, index) => `#tag${index}`) }),
            ).success,
        ).toBe(false);
        expect(
            campaignCopySchema.safeParse(
                copy({
                    lead_form_questions: Array.from({ length: 11 }, (_, index) => `Q${index}`),
                }),
            ).success,
        ).toBe(false);
    });
});

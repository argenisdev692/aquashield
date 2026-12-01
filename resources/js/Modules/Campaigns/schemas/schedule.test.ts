import { describe, expect, it } from 'vitest';
import { campaignCopyPayload, campaignScheduleSchema, toDateTimeLocal, toUtcIso } from './schedule';
import type { CampaignRow } from '../types';

const campaign = (overrides: Partial<CampaignRow> = {}): CampaignRow => ({
    uuid: '0192f0c0-0000-7000-8000-000000000001',
    status: 'script_approved',
    topic: 'Storm damage',
    brief: null,
    service: null,
    offer: null,
    additionalInstructions: null,
    aspectRatio: '9:16',
    targetDuration: 30,
    voiceId: null,
    headline: 'A headline',
    primaryText: 'A body',
    description: null,
    callToAction: 'GET_QUOTE',
    hashtags: ['#one'],
    leadFormQuestions: [],
    funnelStage: 'tofu',
    platform: 'both',
    adFormat: 'reel',
    language: 'es',
    provider: 'openai',
    scriptVersion: 1,
    approvedScriptVersion: 1,
    approvedStoryboardVersion: 1,
    approvedAt: null,
    videoApprovedAt: null,
    scheduledAt: null,
    estimatedCostMinor: 0,
    spentCostMinor: 0,
    qualityWarning: false,
    qualityWarningMessage: null,
    overallScoreAvg: null,
    coverImageUrl: null,
    creatorName: null,
    createdAt: null,
    deletedAt: null,
    ...overrides,
});

describe('campaign schedule', () => {
    it('requires a future datetime-local value', () => {
        expect(
            campaignScheduleSchema.safeParse({
                scheduled_at: toDateTimeLocal('2030-01-01T10:00:00Z'),
            }).success,
        ).toBe(true);
        expect(campaignScheduleSchema.safeParse({ scheduled_at: '' }).success).toBe(false);
        expect(campaignScheduleSchema.safeParse({ scheduled_at: '2020-01-01T10:00' }).success).toBe(
            false,
        );
    });

    it('round-trips a local datetime through UTC', () => {
        const local = '2027-03-14T18:30';
        const iso = toUtcIso(local);

        expect(iso).not.toBeNull();
        expect(toDateTimeLocal(iso)).toBe(local);
        expect(toUtcIso('')).toBeNull();
    });

    it('carries the current copy unchanged for a schedule or cancel', () => {
        expect(campaignCopyPayload(campaign())).toEqual({
            headline: 'A headline',
            primary_text: 'A body',
            description: '',
            call_to_action: 'GET_QUOTE',
            hashtags: ['#one'],
            lead_form_questions: [],
        });
    });
});

import { describe, expect, it } from 'vitest';
import {
    CAMPAIGN_STATUS_ACTIVE_POLL_INTERVAL_MS,
    CAMPAIGN_STATUS_POLL_INTERVAL_MS,
    campaignStatusPollInterval,
} from './useCampaignStatus';
import type { CampaignStatus } from '../types';

describe('campaign status polling', () => {
    it.each<CampaignStatus>([
        'script_generating',
        'assets_generating',
        'video_generation_pending',
        'video_generating',
        'assembly_pending',
        'assembling',
    ])('polls %s quickly while a worker can be running', (status) => {
        expect(campaignStatusPollInterval(status, false)).toBe(
            CAMPAIGN_STATUS_ACTIVE_POLL_INTERVAL_MS,
        );
    });

    it.each<CampaignStatus>([
        'draft',
        'script_review',
        'script_approved',
        'assets_review',
        'completed',
        'failed',
        'published',
        'scheduled',
    ])('keeps a slow heartbeat for %s', (status) => {
        expect(campaignStatusPollInterval(status, false)).toBe(CAMPAIGN_STATUS_POLL_INTERVAL_MS);
    });

    it('stops polling after a transport error', () => {
        expect(campaignStatusPollInterval('assets_generating', true)).toBe(false);
    });
});

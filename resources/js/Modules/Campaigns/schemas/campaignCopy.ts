import { z } from 'zod';

/**
 * Mirror of `UpdateCampaignData::rules()` for the human review pass. The
 * backend has no max on `primary_text`; the UI bounds it so a paste cannot
 * queue a megabyte of copy.
 */
export const campaignCopySchema = z.object({
    headline: z.string().min(1, 'Add the ad headline.').max(255),
    primary_text: z.string().min(1, 'Add the primary text.').max(5000),
    description: z.string().max(500),
    call_to_action: z.string().min(1, 'Add the call to action.').max(100),
    hashtags: z.array(z.string().max(50)).max(20),
    lead_form_questions: z.array(z.string().max(255)).max(10),
});

export type CampaignCopyForm = z.infer<typeof campaignCopySchema>;

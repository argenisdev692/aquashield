import { z } from 'zod';
import type { CampaignRow } from '../types';

/**
 * The date field is a local `datetime-local` value; the wire value is UTC.
 * The server also validates `after:now`, but the client stops an obvious
 * past date before a publish-like request.
 */
export const campaignScheduleSchema = z.object({
    scheduled_at: z
        .string()
        .min(1, 'Choose the publish date and time.')
        .refine((value) => {
            const date = new Date(value);

            return !Number.isNaN(date.getTime()) && date.getTime() > Date.now();
        }, 'Choose a future date and time.'),
});

export type CampaignScheduleForm = z.infer<typeof campaignScheduleSchema>;

/** Convert the server's UTC ISO timestamp into a `datetime-local` value. */
export function toDateTimeLocal(value: string | null): string {
    if (value === null || value === '') {
        return '';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    const local = new Date(date.getTime() - date.getTimezoneOffset() * 60_000);

    return local.toISOString().slice(0, 16);
}

/** Convert a `datetime-local` value to the UTC ISO string Laravel expects. */
export function toUtcIso(value: string): string | null {
    if (value.trim() === '') {
        return null;
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? null : date.toISOString();
}

/**
 * The schedule/cancel payload must carry the *current* copy unchanged; any
 * difference is a script revision and the handler would return to review
 * instead of scheduling.
 */
export const campaignCopyPayload = (campaign: CampaignRow) => ({
    headline: campaign.headline ?? '',
    primary_text: campaign.primaryText ?? '',
    description: campaign.description ?? '',
    call_to_action: campaign.callToAction ?? '',
    hashtags: campaign.hashtags ?? [],
    lead_form_questions: campaign.leadFormQuestions ?? [],
});

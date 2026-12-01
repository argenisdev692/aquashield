import { z } from 'zod';

export const campaignBriefSchema = z.object({
    topic: z.string().min(3, 'Give the campaign a short name.').max(255),
    brief: z.string().min(20, 'Describe the campaign in at least 20 characters.').max(5000),
    service: z.string().max(255),
    offer: z.string().max(255),
    audience: z.string().max(255),
    additional_instructions: z.string().max(2000),
    business_goal: z.enum(['awareness', 'engagement', 'leads', 'sales', 'retention']),
    brand_voice: z.enum(['professional', 'conversational', 'trendy', 'inspirational', 'humorous']),
    funnel_stage: z.enum(['tofu', 'mofu', 'bofu', 'loyalty']),
    language: z.enum(['es', 'en', 'pt-PT']),
    platform: z.enum(['facebook', 'instagram', 'both']),
    ad_format: z.enum(['feed', 'story', 'reel', 'carousel', 'lead_form']),
    aspect_ratio: z.enum(['9:16', '1:1', '16:9']),
    target_duration: z
        .number()
        .int()
        .refine((value) => [15, 30, 60].includes(value), {
            message: 'Choose 15, 30 or 60 seconds.',
        }),
    provider: z.enum(['openai', 'anthropic', 'gemini']),
});

export type CampaignBriefForm = z.infer<typeof campaignBriefSchema>;

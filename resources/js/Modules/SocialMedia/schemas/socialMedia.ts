import { z } from 'zod';

export const providerOptions = [
    { value: 'openai', label: 'OpenAI' },
    { value: 'anthropic', label: 'Anthropic' },
    { value: 'gemini', label: 'Gemini' },
] as const;

export const languageOptions = [
    { value: 'en', label: 'English' },
    { value: 'es', label: 'Spanish (LatAm)' },
    { value: 'pt-PT', label: 'Portuguese (Portugal)' },
] as const;

export const businessGoalOptions = [
    { value: 'awareness', label: 'Awareness' },
    { value: 'engagement', label: 'Engagement' },
    { value: 'viral', label: 'Viral reach' },
    { value: 'leads', label: 'Leads' },
    { value: 'sales', label: 'Sales' },
    { value: 'community', label: 'Community' },
] as const;

export const brandVoiceOptions = [
    { value: 'professional', label: 'Professional' },
    { value: 'conversational', label: 'Conversational' },
    { value: 'trendy', label: 'Trendy' },
    { value: 'inspirational', label: 'Inspirational' },
    { value: 'humorous', label: 'Humorous' },
] as const;

export const funnelStageOptions = [
    { value: 'tofu', label: 'TOFU — reach' },
    { value: 'mofu', label: 'MOFU — trust' },
    { value: 'bofu', label: 'BOFU — conversion' },
] as const;

export const platformOptions = [
    { value: 'linkedin', label: 'LinkedIn' },
    { value: 'twitter', label: 'Twitter / X' },
    { value: 'instagram', label: 'Instagram' },
    { value: 'facebook', label: 'Facebook' },
    { value: 'tiktok', label: 'TikTok' },
] as const;

export const imageModeOptions = [
    { value: 'none', label: 'None — prompts only, no image cost' },
    { value: 'base', label: 'Base — palette background plates' },
    { value: 'full', label: 'Full — cover + five platform graphics' },
] as const;

export const contentStatusOptions = [
    { value: 'draft', label: 'Draft' },
    { value: 'ready', label: 'Ready' },
    { value: 'needs_review', label: 'Needs review' },
    { value: 'scheduled', label: 'Scheduled' },
] as const;

export const filterStatusOptions = [
    ...contentStatusOptions,
    { value: 'published', label: 'Published' },
    { value: 'generating', label: 'Generating' },
    { value: 'suspended', label: 'Suspended' },
] as const;

const optionalText = (max: number) => z.string().max(max);

export const manualIdeaSchema = z.object({
    title: z.string().trim().min(1, 'Give the idea a title.').max(500),
    niche: optionalText(255),
    angle: optionalText(500),
    hook: optionalText(500),
    key_trend: optionalText(255),
    audience: optionalText(255),
    platform: z.string(),
    funnel_stage: z.string(),
    business_goal: z.string(),
});

export type ManualIdeaForm = z.infer<typeof manualIdeaSchema>;

export const manualIdeaEmpty: ManualIdeaForm = {
    title: '',
    niche: '',
    angle: '',
    hook: '',
    key_trend: '',
    audience: '',
    platform: '',
    funnel_stage: '',
    business_goal: '',
};

export const aiTopicsSchema = z.object({
    provider: z.string().min(1),
    language: z.string().min(1),
    niche: optionalText(255),
    audience: optionalText(255),
    business_goal: z.string(),
});

export type AiTopicsForm = z.infer<typeof aiTopicsSchema>;

export const aiTopicsInitial: AiTopicsForm = {
    provider: 'openai',
    language: 'en',
    niche: '',
    audience: '',
    business_goal: 'awareness',
};

export const generateSchema = z.object({
    topic: z.string().trim().min(1, 'A topic is required.').max(500),
    provider: z.string().min(1),
    language: z.string().min(1),
    business_goal: z.string().min(1),
    brand_voice: z.string().min(1),
    funnel_stage: z.string().min(1),
    angle: optionalText(500),
    hook: optionalText(500),
    key_trend: optionalText(255),
    niche: optionalText(255),
    audience: optionalText(255),
    image_mode: z.enum(['full', 'base', 'none']),
    generate_voiceover: z.boolean(),
});

export type GenerateForm = z.infer<typeof generateSchema>;

export const editContentSchema = z.object({
    headline: z.string().trim().min(1, 'A headline is required.').max(255),
    body: z.string().trim().min(1, 'The body is required.'),
    call_to_action: z.string().trim().min(1, 'A call to action is required.').max(500),
    hashtags: z.array(z.string()).max(20),
    status: z.enum(['draft', 'ready', 'needs_review', 'published', 'scheduled']),
    scheduled_at: z.string(),
    platforms: z.array(
        z.object({
            platform: z.string(),
            adapted_content: z.string().trim().min(1, 'Platform copy is required.').max(5000),
            hashtags: z.array(z.string()).max(30),
            is_thread: z.boolean(),
            thread_tweets: z.array(z.string().max(280)).max(25),
            image_url: z.string().nullable(),
        }),
    ),
});

export type EditContentForm = z.infer<typeof editContentSchema>;

export const statusLabel = (status: string): string =>
    contentStatusOptions.find((option) => option.value === status)?.label ??
    status.replaceAll('_', ' ');

export const statusVariant = (
    status: string,
): 'default' | 'success' | 'warning' | 'destructive' | 'outline' => {
    if (status === 'published') {
        return 'success';
    }

    if (status === 'needs_review' || status === 'quality_warning') {
        return 'warning';
    }

    if (status === 'scheduled') {
        return 'default';
    }

    if (status === 'draft') {
        return 'outline';
    }

    return 'default';
};

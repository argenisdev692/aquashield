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

/**
 * Editor guidance only — X's limit depends on the account tier and networks
 * change limits without notice. The server stores the copy; this map powers the
 * live counter and the over-limit warning.
 */
export const platformCharacterLimits: Readonly<Record<string, number>> = {
    linkedin: 3000,
    twitter: 280,
    instagram: 2200,
    facebook: 63206,
    tiktok: 2200,
};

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
    topic: z.string().trim().min(1, 'A topic is required.').max(255),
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

export const editContentSchema = z
    .object({
        headline: z.string().trim().min(1, 'A headline is required.').max(255),
        body: z.string().trim().min(1, 'The body is required.'),
        call_to_action: z.string().trim().min(1, 'A call to action is required.').max(500),
        hashtags: z.array(z.string().max(50, 'Each hashtag is capped at 50 characters.')).max(20),
        status: z.enum(['draft', 'ready', 'needs_review', 'published', 'scheduled']),
        scheduled_at: z.string(),
        platforms: z.array(
            z.object({
                platform: z.string(),
                adapted_content: z.string().trim().min(1, 'Platform copy is required.').max(5000),
                hashtags: z
                    .array(z.string().max(50, 'Each hashtag is capped at 50 characters.'))
                    .max(30),
                is_thread: z.boolean(),
                thread_tweets: z.array(z.string().max(280)).max(25),
                image_url: z.string().nullable(),
            }),
        ),
    })
    .superRefine((values, context) => {
        if (values.status !== 'scheduled') {
            return;
        }

        if (values.scheduled_at.trim() === '') {
            context.addIssue({
                code: 'custom',
                path: ['scheduled_at'],
                message: 'Choose a future publication date and time.',
            });

            return;
        }

        const timestamp = Date.parse(values.scheduled_at);

        if (Number.isNaN(timestamp)) {
            context.addIssue({
                code: 'custom',
                path: ['scheduled_at'],
                message: 'Choose a valid publication date and time.',
            });

            return;
        }

        if (timestamp <= Date.now()) {
            context.addIssue({
                code: 'custom',
                path: ['scheduled_at'],
                message: 'Choose a future publication date and time.',
            });
        }
    });

export type EditContentForm = z.infer<typeof editContentSchema>;

/**
 * Convert the server's UTC ISO timestamp into the local wall-clock value a
 * `datetime-local` input expects. The inverse conversion happens at submit
 * time so the wire format stays UTC.
 */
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

/** Convert a `datetime-local` value to the UTC ISO string Laravel validates. */
export function toUtcIso(value: string): string | null {
    if (value.trim() === '') {
        return null;
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? null : date.toISOString();
}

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

import { z } from 'zod';

/**
 * Mirror of `CampaignSceneData::rules()`. The server stays authoritative; this
 * catches the typo/empty/too-long cases before a paid queue dispatch.
 */
export const campaignSceneSchema = z.object({
    duration: z
        .number()
        .int()
        .min(1, 'A scene must last at least 1 second.')
        .max(30, 'A scene can last at most 30 seconds.'),
    voiceover: z.string().min(1, 'Add the narration.').max(2000),
    visual_description: z.string().min(1, 'Describe the visual.').max(2000),
    image_prompt: z.string().min(1, 'Add the image prompt.').max(2000),
    video_prompt: z.string().min(1, 'Add the video prompt.').max(2000),
    on_screen_text: z.string().max(200),
    transition: z.string().max(50),
});

export type CampaignSceneForm = z.infer<typeof campaignSceneSchema>;

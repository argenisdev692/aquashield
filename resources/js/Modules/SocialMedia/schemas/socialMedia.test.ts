import { describe, expect, it } from 'vitest';
import {
    editContentSchema,
    generateSchema,
    toDateTimeLocal,
    toUtcIso,
    type EditContentForm,
} from './socialMedia';

const baseEdit: EditContentForm = {
    headline: 'Headline',
    body: 'Body',
    call_to_action: 'Book a call',
    hashtags: ['#roofing'],
    status: 'ready',
    scheduled_at: '',
    platforms: [],
};

describe('social media scheduling', () => {
    it('round-trips a UTC timestamp through the local datetime-local value', () => {
        const iso = '2026-12-01T14:00:00.000Z';
        const local = toDateTimeLocal(iso);

        expect(local).not.toBe('');
        expect(toUtcIso(local)).toBe(iso);
    });

    it('requires a future date when the status is scheduled', () => {
        expect(
            editContentSchema.safeParse({ ...baseEdit, status: 'scheduled', scheduled_at: '' })
                .success,
        ).toBe(false);

        expect(
            editContentSchema.safeParse({
                ...baseEdit,
                status: 'scheduled',
                scheduled_at: '2000-01-01T10:00',
            }).success,
        ).toBe(false);

        expect(
            editContentSchema.safeParse({
                ...baseEdit,
                status: 'scheduled',
                scheduled_at: '2030-01-01T10:00',
            }).success,
        ).toBe(true);
    });

    it('caps each hashtag at the server limit', () => {
        const result = editContentSchema.safeParse({
            ...baseEdit,
            hashtags: ['#'.concat('x'.repeat(51))],
        });

        expect(result.success).toBe(false);
    });
});

describe('social media generation limits', () => {
    const baseGenerate = {
        topic: 'A topic',
        provider: 'openai',
        language: 'en',
        business_goal: 'awareness',
        brand_voice: 'professional',
        funnel_stage: 'tofu',
        angle: '',
        hook: '',
        key_trend: '',
        niche: '',
        audience: '',
        image_mode: 'none' as const,
        generate_voiceover: false,
    };

    it('matches the server topic cap of 255 characters', () => {
        expect(generateSchema.safeParse({ ...baseGenerate, topic: 'x'.repeat(256) }).success).toBe(
            false,
        );
        expect(generateSchema.safeParse({ ...baseGenerate, topic: 'x'.repeat(255) }).success).toBe(
            true,
        );
    });
});

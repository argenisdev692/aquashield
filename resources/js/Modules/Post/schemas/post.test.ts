import { describe, expect, it } from 'vitest';
import { emptyPostForm, postSchema, toDateTimeLocal, toPostPayload, type PostForm } from './post';

const categoryUuid = '0192f0c0-0000-7000-8000-000000000001';

const validForm = (): PostForm => ({
    ...emptyPostForm([{ uuid: categoryUuid }]),
    title: 'Water damage documentation',
    content: '<h2>Start with the source</h2><p>Document every affected material.</p>',
    excerpt: 'A practical documentation guide.',
});

describe('postSchema', () => {
    it('accepts a complete draft with supported rich text', () => {
        expect(postSchema.safeParse(validForm()).success).toBe(true);
    });

    it('requires the title, content, category and status', () => {
        const result = postSchema.safeParse({
            ...validForm(),
            title: '',
            content: '',
            category_uuid: '',
            status: '',
        });

        expect(result.success).toBe(false);

        if (!result.success) {
            expect(result.error.issues.map((issue) => issue.path[0])).toEqual(
                expect.arrayContaining(['title', 'content', 'category_uuid', 'status']),
            );
        }
    });

    it('requires a valid future-facing date value for scheduled posts', () => {
        const missing = postSchema.safeParse({
            ...validForm(),
            status: 'scheduled',
            scheduled_at: null,
        });
        const invalid = postSchema.safeParse({
            ...validForm(),
            status: 'scheduled',
            scheduled_at: 'not-a-date',
        });
        const past = postSchema.safeParse({
            ...validForm(),
            status: 'scheduled',
            scheduled_at: new Date(Date.now() - 60_000).toISOString(),
        });

        expect(missing.success).toBe(false);
        expect(invalid.success).toBe(false);
        expect(past.success).toBe(false);

        if (!missing.success && !invalid.success && !past.success) {
            expect(missing.error.issues.some((issue) => issue.path[0] === 'scheduled_at')).toBe(
                true,
            );
            expect(invalid.error.issues.some((issue) => issue.path[0] === 'scheduled_at')).toBe(
                true,
            );
            expect(past.error.issues.some((issue) => issue.path[0] === 'scheduled_at')).toBe(true);
        }
    });

    it('enforces the server cover MIME and size limits', () => {
        const wrongType = new File(['image'], 'cover.gif', { type: 'image/gif' });
        const tooLarge = new File([new Uint8Array(4 * 1024 * 1024 + 1)], 'cover.png', {
            type: 'image/png',
        });

        expect(postSchema.safeParse({ ...validForm(), cover_image: wrongType }).success).toBe(
            false,
        );
        expect(postSchema.safeParse({ ...validForm(), cover_image: tooLarge }).success).toBe(false);
    });

    it('accepts an optional AI generation reference and rejects a malformed one', () => {
        const generationUuid = '0192f0c0-0000-7000-8000-0000000000aa';

        expect(
            postSchema.safeParse({ ...validForm(), generation_uuid: generationUuid }).success,
        ).toBe(true);
        expect(postSchema.safeParse({ ...validForm(), generation_uuid: null }).success).toBe(true);
        expect(
            postSchema.safeParse({ ...validForm(), generation_uuid: 'not-a-uuid' }).success,
        ).toBe(false);
    });
});

describe('toDateTimeLocal', () => {
    it('round-trips a local datetime value in the current timezone', () => {
        const local = '2026-12-01T10:00';

        expect(toDateTimeLocal(new Date(local).toISOString())).toBe(local);
    });

    it('returns null for an invalid date', () => {
        expect(toDateTimeLocal('not-a-date')).toBeNull();
    });
});

describe('toPostPayload', () => {
    it('clears scheduling for non-scheduled posts and normalizes empty SEO fields', () => {
        const payload = toPostPayload({
            ...validForm(),
            status: 'published',
            scheduled_at: '2026-12-01T10:00',
            meta_title: '',
            meta_description: '   ',
        });

        expect(payload.scheduled_at).toBeNull();
        expect(payload.meta_title).toBeNull();
        expect(payload.meta_description).toBeNull();
    });

    it('converts a local schedule to UTC and preserves cover intent', () => {
        const cover = new File(['image'], 'cover.png', { type: 'image/png' });
        const payload = toPostPayload({
            ...validForm(),
            status: 'scheduled',
            scheduled_at: '2026-12-01T10:00',
            cover_image: cover,
            remove_cover: false,
        });

        expect(payload.scheduled_at).toBe(new Date('2026-12-01T10:00').toISOString());
        expect(payload.cover_image).toBe(cover);
        expect(payload.remove_cover).toBe(false);
    });

    it('sends the trimmed value the schema validated', () => {
        const payload = toPostPayload({
            ...validForm(),
            title: '  Water damage documentation  ',
            excerpt: '  A practical guide.  ',
            meta_title: '  Water damage  ',
        });

        expect(payload.title).toBe('Water damage documentation');
        expect(payload.excerpt).toBe('A practical guide.');
        expect(payload.meta_title).toBe('Water damage');
    });

    it('keeps the AI generation reference so the server can attach the metadata', () => {
        const generationUuid = '0192f0c0-0000-7000-8000-0000000000aa';
        const payload = toPostPayload({ ...validForm(), generation_uuid: generationUuid });

        expect(payload.generation_uuid).toBe(generationUuid);
    });
});

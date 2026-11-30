import { z } from 'zod';

const imageMimeTypes = ['image/jpeg', 'image/png', 'image/webp'];

/** Client mirror of PostMutationRequest. Laravel remains authoritative. */
export const postSchema = z
    .object({
        title: z.string().trim().min(1, 'Enter a post title').max(180, '180 characters maximum'),
        content: z
            .string()
            .min(1, 'Write the post content')
            .max(100000, '100000 characters maximum'),
        excerpt: z.string().trim().max(500, '500 characters maximum'),
        meta_title: z.string().trim().max(180, '180 characters maximum'),
        meta_description: z.string().trim().max(320, '320 characters maximum'),
        meta_keywords: z.string().trim().max(500, '500 characters maximum'),
        category_uuid: z.uuid('Choose a category'),
        status: z.enum(['draft', 'scheduled', 'published'], { error: 'Choose a valid status' }),
        scheduled_at: z.string().nullable(),
        cover_image: z
            .instanceof(File, { error: 'Choose a JPEG, PNG or WebP image' })
            .refine((file) => imageMimeTypes.includes(file.type), {
                error: 'Choose a JPEG, PNG or WebP image',
            })
            .refine((file) => file.size <= 4 * 1024 * 1024, {
                error: 'The image must be 4 MB or smaller',
            })
            .nullable(),
        remove_cover: z.boolean(),
        generation_uuid: z.uuid().nullable(),
    })
    .superRefine((values, context) => {
        if (values.status === 'scheduled' && !values.scheduled_at) {
            context.addIssue({
                code: 'custom',
                path: ['scheduled_at'],
                message: 'Choose a future publication date and time',
            });
        }

        if (values.scheduled_at !== null && values.scheduled_at !== '') {
            const timestamp = Date.parse(values.scheduled_at);

            if (Number.isNaN(timestamp)) {
                context.addIssue({
                    code: 'custom',
                    path: ['scheduled_at'],
                    message: 'Choose a valid publication date and time',
                });
            } else if (values.status === 'scheduled' && timestamp <= Date.now()) {
                context.addIssue({
                    code: 'custom',
                    path: ['scheduled_at'],
                    message: 'Choose a future publication date and time',
                });
            }
        }
    });

export type PostForm = z.infer<typeof postSchema>;
export type PostStatus = Modules.Post.Domain.Enums.PostStatus;

export const postStatusOptions: { value: PostStatus; label: string }[] = [
    { value: 'draft', label: 'Draft' },
    { value: 'scheduled', label: 'Scheduled' },
    { value: 'published', label: 'Published' },
];

/** The one label map the tag, the select and the sticky bar read. */
export function postStatusLabel(status: PostStatus): string {
    return postStatusOptions.find((option) => option.value === status)?.label ?? status;
}

export function isPostStatus(value: string): value is PostStatus {
    return value === 'draft' || value === 'scheduled' || value === 'published';
}

export function toDateTimeLocal(value: string | null): string | null {
    if (value === null) {
        return null;
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return null;
    }

    const local = new Date(date.getTime() - date.getTimezoneOffset() * 60_000);

    return local.toISOString().slice(0, 16);
}

export function emptyPostForm(categoryOptions: readonly { uuid: string }[]): PostForm {
    return {
        title: '',
        content: '',
        excerpt: '',
        meta_title: '',
        meta_description: '',
        meta_keywords: '',
        category_uuid: categoryOptions[0]?.uuid ?? '',
        status: 'draft',
        scheduled_at: null,
        cover_image: null,
        remove_cover: false,
        generation_uuid: null,
    };
}

export function toPostForm(post: Modules.Post.Application.DTOs.PostData): PostForm {
    return {
        title: post.title,
        content: post.content,
        excerpt: post.excerpt ?? '',
        meta_title: post.meta_title ?? '',
        meta_description: post.meta_description ?? '',
        meta_keywords: post.meta_keywords ?? '',
        category_uuid: post.category.uuid,
        status: isPostStatus(post.status) ? post.status : 'draft',
        scheduled_at: toDateTimeLocal(post.scheduled_at),
        cover_image: null,
        remove_cover: false,
        generation_uuid: null,
    };
}

export function toPostPayload(data: PostForm) {
    /*
     * The schema trims for validation; the payload has to send the same value.
     * Otherwise a title that passes the client's `max(180)` on its trimmed
     * length can still be rejected by the server's `max:180`, on a field the
     * user cannot see anything wrong with.
     */
    const title = data.title.trim();
    const excerpt = data.excerpt.trim();
    const metaTitle = data.meta_title.trim();
    const metaDescription = data.meta_description.trim();
    const metaKeywords = data.meta_keywords.trim();

    return {
        title,
        content: data.content,
        excerpt: excerpt === '' ? null : excerpt,
        meta_title: metaTitle === '' ? null : metaTitle,
        meta_description: metaDescription === '' ? null : metaDescription,
        meta_keywords: metaKeywords === '' ? null : metaKeywords,
        category_uuid: data.category_uuid,
        status: data.status,
        scheduled_at:
            data.status === 'scheduled' && data.scheduled_at
                ? new Date(data.scheduled_at).toISOString()
                : null,
        cover_image: data.cover_image,
        remove_cover: data.remove_cover,
        generation_uuid: data.generation_uuid,
    };
}

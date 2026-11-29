import { z } from 'zod';

const imageMimeTypes = ['image/jpeg', 'image/png', 'image/webp'];

/**
 * Client-side mirror of StoreBlogCategoryRequest / UpdateBlogCategoryRequest.
 * Laravel remains authoritative and re-checks every value, including image
 * dimensions and the decoded raster content.
 */
export const blogCategorySchema = z.object({
    blog_category_name: z
        .string()
        .trim()
        .min(1, 'Enter the category name')
        .max(150, '150 characters maximum'),
    blog_category_slug: z
        .string()
        .trim()
        .max(180, '180 characters maximum')
        .refine((value) => value === '' || /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(value), {
            error: 'Use lowercase letters, numbers and single hyphens',
        }),
    blog_category_description: z.string().trim().max(5000, '5000 characters maximum'),
    blog_category_image: z
        .instanceof(File, { error: 'Choose a JPEG, PNG or WebP image' })
        .refine((file) => imageMimeTypes.includes(file.type), {
            error: 'Choose a JPEG, PNG or WebP image',
        })
        .refine((file) => file.size <= 2 * 1024 * 1024, {
            error: 'The image must be 2 MB or smaller',
        })
        .nullable(),
    status: z.enum(['active', 'suspended'], { error: 'Choose a valid status' }),
});

export type BlogCategoryForm = z.infer<typeof blogCategorySchema>;

export const emptyBlogCategoryForm = (): BlogCategoryForm => ({
    blog_category_name: '',
    blog_category_slug: '',
    blog_category_description: '',
    blog_category_image: null,
    status: 'active',
});

export function toBlogCategoryForm(category: Modules.Blog.Data.BlogCategoryData): BlogCategoryForm {
    return {
        blog_category_name: category.blog_category_name,
        blog_category_slug: category.blog_category_slug,
        blog_category_description: category.blog_category_description ?? '',
        blog_category_image: null,
        status: category.status === 'suspended' ? 'suspended' : 'active',
    };
}

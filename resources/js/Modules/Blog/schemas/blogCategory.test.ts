// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { blogCategorySchema, emptyBlogCategoryForm, toBlogCategoryForm } from './blogCategory';

const category: Modules.Blog.Data.BlogCategoryData = {
    uuid: '0192f0c0-0000-7000-8000-000000000001',
    blog_category_name: 'Water Mitigation',
    blog_category_slug: 'water-mitigation',
    blog_category_description: 'Drying and restoration',
    blog_category_image: 'blog-categories/water.webp',
    image_url: '/storage/blog-categories/water.webp',
    status: 'active',
    posts_count: 0,
    created_by: 'Aqua Shield',
    created_at: '2026-11-29T10:00:00Z',
    updated_at: '2026-11-29T10:00:00Z',
    deleted_at: null,
};

describe('blogCategorySchema', () => {
    it('accepts valid category payloads', () => {
        expect(
            blogCategorySchema.safeParse({
                ...emptyBlogCategoryForm(),
                blog_category_name: 'New category',
            }).success,
        ).toBe(true);
        expect(
            blogCategorySchema.safeParse({
                ...emptyBlogCategoryForm(),
                blog_category_name: ' Roofing ',
                blog_category_slug: 'roofing',
                status: 'suspended',
            }).success,
        ).toBe(true);
    });

    it('rejects invalid names, slugs, statuses and image files', () => {
        expect(
            blogCategorySchema.safeParse({
                ...emptyBlogCategoryForm(),
                blog_category_name: '',
            }).success,
        ).toBe(false);
        expect(
            blogCategorySchema.safeParse({
                ...emptyBlogCategoryForm(),
                blog_category_slug: 'Not A Slug',
            }).success,
        ).toBe(false);
        expect(
            blogCategorySchema.safeParse({
                ...emptyBlogCategoryForm(),
                status: 'deleted',
            }).success,
        ).toBe(false);
        expect(
            blogCategorySchema.safeParse({
                ...emptyBlogCategoryForm(),
                blog_category_image: new File(['payload'], 'payload.php', {
                    type: 'application/x-httpd-php',
                }),
            }).success,
        ).toBe(false);
        expect(
            blogCategorySchema.safeParse({
                ...emptyBlogCategoryForm(),
                blog_category_image: new File([new Uint8Array(2 * 1024 * 1024 + 1)], 'large.png', {
                    type: 'image/png',
                }),
            }).success,
        ).toBe(false);
    });

    it('maps the generated category DTO to form values without mirroring it', () => {
        expect(toBlogCategoryForm(category)).toEqual({
            blog_category_name: 'Water Mitigation',
            blog_category_slug: 'water-mitigation',
            blog_category_description: 'Drying and restoration',
            blog_category_image: null,
            status: 'active',
        });
        expect(
            toBlogCategoryForm({
                ...category,
                blog_category_description: null,
                status: 'suspended',
            }).blog_category_description,
        ).toBe('');
    });
});

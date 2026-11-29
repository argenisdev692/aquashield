import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import BlogCategoryForm from './components/BlogCategoryForm';

interface BlogCategoriesEditProps {
    category: Modules.Blog.Data.BlogCategoryDetailData;
}

export default function BlogCategoriesEdit({ category }: BlogCategoriesEditProps) {
    return (
        <AppLayout title={`Edit ${category.data.blog_category_name}`}>
            <Head title={`Edit ${category.data.blog_category_name}`} />

            <div className="mb-6">
                <h2 className="text-xl font-semibold tracking-tight text-surface-900 dark:text-surface-0">
                    {category.data.blog_category_name}
                </h2>
                <p className="mt-1 text-sm text-surface-600 dark:text-surface-300">
                    Update the category details, image or publication status.
                </p>
            </div>

            <BlogCategoryForm category={category.data} />
        </AppLayout>
    );
}

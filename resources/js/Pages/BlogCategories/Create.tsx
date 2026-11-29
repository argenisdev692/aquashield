import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import BlogCategoryForm from './components/BlogCategoryForm';

export default function BlogCategoriesCreate() {
    return (
        <AppLayout title="Create blog category">
            <Head title="Create blog category" />

            <div className="mb-6">
                <h2 className="text-xl font-semibold tracking-tight text-surface-900 dark:text-surface-0">
                    New category
                </h2>
                <p className="mt-1 text-sm text-surface-600 dark:text-surface-300">
                    Add the name, optional summary, image and publication status.
                </p>
            </div>

            <BlogCategoryForm />
        </AppLayout>
    );
}

import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import AppLayout from '@/Layouts/AppLayout';
import PostForm from './components/PostForm';

type EditPostProps = {
    post: { data: Modules.Post.Application.DTOs.PostData };
    categoryOptions: Modules.Post.Application.DTOs.PostCategoryData[];
    returnTo: string;
};

export default function PostsEdit({ post, categoryOptions, returnTo }: EditPostProps) {
    const record = post.data;

    return (
        <AppLayout
            title="Edit post"
            subtitle={record.title}
            actions={
                <Button
                    render={<Link href={returnTo} />}
                    nativeButton={false}
                    variant="outline"
                    size="header"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    Back
                </Button>
            }
        >
            <Head title={`Edit ${record.title}`} />

            <PostForm categoryOptions={categoryOptions} post={record} returnTo={returnTo} />
        </AppLayout>
    );
}

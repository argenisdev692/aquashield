import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import AppLayout from '@/Layouts/AppLayout';
import PostForm from './components/PostForm';

type CreatePostProps = {
    aiOptions: Modules.Post.Application.DTOs.PostAiOptionsData;
    categoryOptions: Modules.Post.Application.DTOs.PostCategoryData[];
    returnTo: string;
};

export default function PostsCreate({ aiOptions, categoryOptions, returnTo }: CreatePostProps) {
    return (
        <AppLayout
            title="Create post"
            subtitle="Draft, polish and publish an article for the public blog."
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
            <Head title="Create post" />

            <PostForm aiOptions={aiOptions} categoryOptions={categoryOptions} returnTo={returnTo} />
        </AppLayout>
    );
}

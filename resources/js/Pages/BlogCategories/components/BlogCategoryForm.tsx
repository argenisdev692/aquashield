import { router } from '@inertiajs/react';
import { CrudDialog } from '@/Components/DataTable';
import {
    FormErrorSummary,
    ImageDropzone,
    SelectField,
    StickyFormBar,
    TextareaField,
    TextField,
} from '@/Components/Forms';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { useNavigationGuard } from '@/lib/leave-guard';
import {
    blogCategorySchema,
    emptyBlogCategoryForm,
    toBlogCategoryForm,
} from '@/Modules/Blog/schemas/blogCategory';

type BlogCategory = Modules.Blog.Data.BlogCategoryData;

interface BlogCategoryFormProps {
    category?: BlogCategory;
}

export default function BlogCategoryForm({ category }: BlogCategoryFormProps) {
    const editing = category !== undefined;
    const { form, errors, submit, submitAttempts, touch, setField } = useZodForm({
        initial: category === undefined ? emptyBlogCategoryForm() : toBlogCategoryForm(category),
        schema: blogCategorySchema,
    });

    useUnsavedChangesWarning(form.isDirty);
    const navigationGuard = useNavigationGuard(form.isDirty);
    const returnTo =
        category === undefined ? '/blog-categories' : `/blog-categories/${category.uuid}`;

    const onSubmit = (event: React.SubmitEvent<HTMLFormElement>): void => {
        event.preventDefault();

        submit(() => {
            if (category === undefined) {
                form.post('/blog-categories', {
                    preserveScroll: true,
                    preserveState: 'errors',
                });

                return;
            }

            form.put(`/blog-categories/${category.uuid}`, {
                preserveScroll: true,
                preserveState: 'errors',
            });
        });
    };

    return (
        <>
            <form
                onSubmit={onSubmit}
                className="flex w-full flex-col gap-6"
                noValidate
                inert={form.processing}
            >
                <FormErrorSummary
                    errors={errors}
                    labels={{
                        blog_category_name: 'Category name',
                        blog_category_slug: 'Slug',
                        blog_category_description: 'Description',
                        blog_category_image: 'Category image',
                        status: 'Status',
                    }}
                    submitAttempts={submitAttempts}
                />

                <Card>
                    <CardHeader>
                        <CardTitle>Category details</CardTitle>
                        <CardDescription>
                            The name and slug identify this category in the admin and public blog.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-5 lg:grid-cols-2">
                        <TextField
                            label="Category name"
                            name="blog_category_name"
                            value={form.data.blog_category_name}
                            onChange={(value) => setField('blog_category_name', value)}
                            onBlur={() => touch('blog_category_name')}
                            error={errors.blog_category_name}
                            hint="A unique, reader-facing name."
                            required
                            maxLength={150}
                            autoFocus={!editing}
                            disabled={form.processing}
                        />

                        <TextField
                            label="Slug"
                            name="blog_category_slug"
                            value={form.data.blog_category_slug}
                            onChange={(value) => setField('blog_category_slug', value)}
                            onBlur={() => touch('blog_category_slug')}
                            error={errors.blog_category_slug}
                            hint={
                                editing
                                    ? 'Leave blank to keep the current slug.'
                                    : 'Leave blank to generate it from the name.'
                            }
                            maxLength={180}
                            autoCapitalize="none"
                            spellCheck={false}
                            disabled={form.processing}
                        />

                        <div className="lg:col-span-2">
                            <TextareaField
                                label="Description"
                                name="blog_category_description"
                                value={form.data.blog_category_description}
                                onChange={(value) => setField('blog_category_description', value)}
                                onBlur={() => touch('blog_category_description')}
                                error={errors.blog_category_description}
                                hint="Optional summary shown with this category."
                                rows={5}
                                disabled={form.processing}
                            />
                        </div>

                        <SelectField
                            label="Status"
                            name="status"
                            value={form.data.status}
                            onChange={(value) =>
                                setField('status', value === 'suspended' ? 'suspended' : 'active')
                            }
                            onBlur={() => touch('status')}
                            options={[
                                { value: 'active', label: 'Active' },
                                { value: 'suspended', label: 'Suspended' },
                            ]}
                            error={errors.status}
                            hint="Suspended categories stay in the admin but are hidden from public reads."
                            required
                            disabled={form.processing}
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Category image</CardTitle>
                        <CardDescription>
                            Upload a replacement to change the current image. Existing images are
                            kept until a new file is saved.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4">
                        {category?.image_url ? (
                            <img
                                src={category.image_url}
                                alt={`${category.blog_category_name} category`}
                                className="size-28 rounded-lg object-cover"
                            />
                        ) : null}

                        <ImageDropzone
                            label="Category image"
                            name="blog_category_image"
                            files={
                                form.data.blog_category_image === null
                                    ? []
                                    : [form.data.blog_category_image]
                            }
                            onFilesChange={(files) =>
                                setField('blog_category_image', files[0] ?? null)
                            }
                            accept="image/jpeg,image/png,image/webp"
                            onBlur={() => touch('blog_category_image')}
                            error={errors.blog_category_image}
                            hint="JPEG, PNG or WebP · up to 2 MB. The server validates dimensions and re-encodes the image."
                            disabled={form.processing}
                        />
                    </CardContent>
                </Card>

                <StickyFormBar
                    summary={`${form.data.blog_category_name || 'New category'} · ${form.data.status}`}
                    isDirty={form.isDirty}
                    processing={form.processing}
                    submitLabel={editing ? 'Save category' : 'Create category'}
                    cancelLabel="Cancel"
                    onCancel={() => router.visit(returnTo)}
                    idleLabel={editing ? 'Category loaded' : 'New category'}
                    idleTone="neutral"
                    processingLabel={editing ? 'Saving…' : 'Creating…'}
                />
            </form>

            <CrudDialog
                open={navigationGuard.pendingUrl !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        navigationGuard.cancelLeave();
                    }
                }}
                title="Discard changes?"
                description="This category has unsaved changes. Leaving now discards them."
                confirmLabel="Discard changes"
                cancelLabel="Keep editing"
                confirmVariant="destructive"
                onConfirm={navigationGuard.confirmLeave}
            >
                <p className="text-sm text-surface-700 dark:text-surface-200">
                    The unsaved category details will be lost.
                </p>
            </CrudDialog>
        </>
    );
}

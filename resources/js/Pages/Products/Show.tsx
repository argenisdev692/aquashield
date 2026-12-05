import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Loader2, Pencil, RotateCcw, Trash2 } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { FormAlert } from '@/Components/Forms';
import NotSet from '@/Components/NotSet';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/date';
import { interruptibleWriteHandlers } from '@/lib/inertia-errors';
import Price from '@/Modules/Products/components/Price';

interface Props {
    product: Modules.Products.Data.ProductDetailData;
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
}

function Detail({
    label,
    wide = false,
    children,
}: {
    label: string;
    wide?: boolean;
    children: React.ReactNode;
}) {
    return (
        <div className={wide ? 'sm:col-span-2' : undefined}>
            <dt className="text-xs font-medium tracking-wide text-surface-600 dark:text-surface-300">
                {label}
            </dt>
            <dd className="mt-1 text-sm break-words whitespace-pre-wrap">{children}</dd>
        </div>
    );
}

export default function ProductsShow({ product, canUpdate, canDelete, canRestore }: Props) {
    const record = product.data;
    const name = record.product_name;
    const deleted = record.deleted_at !== null;
    const headingId = useId();
    const detailsRef = useRef<HTMLElement>(null);
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deletePending, setDeletePending] = useState(false);
    const [restorePending, setRestorePending] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const [actionError, setActionError] = useState<string | null>(null);
    // Delete and Restore replace each other, so focus needs somewhere that stays.
    const [wasDeleted, setWasDeleted] = useState(false);

    const askDelete = (): void => {
        setDeleteError(null);
        setWasDeleted(false);
        setDeleteOpen(true);
    };

    const confirmDelete = (): void => {
        if (deletePending) {
            return;
        }

        setDeletePending(true);
        setDeleteError(null);
        router.delete(`/products/${record.uuid}`, {
            preserveScroll: true,
            ...interruptibleWriteHandlers(
                setDeleteError,
                'The product could not be deleted. Try again.',
            ),
            onSuccess: () => {
                setWasDeleted(true);
                setDeleteOpen(false);
            },
            onFinish: () => setDeletePending(false),
        });
    };

    const restore = (): void => {
        if (restorePending) {
            return;
        }

        setRestorePending(true);
        setActionError(null);
        router.patch(
            `/products/${record.uuid}/restore`,
            {},
            {
                preserveScroll: true,
                ...interruptibleWriteHandlers(setActionError),
                onSuccess: () => detailsRef.current?.focus(),
                onFinish: () => setRestorePending(false),
            },
        );
    };

    return (
        <AppLayout title={name}>
            <Head title={name} />

            <div className="flex flex-col gap-6">
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        render={<Link href="/products" />}
                        nativeButton={false}
                        variant="outline"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Products
                    </Button>
                    {canUpdate && !deleted ? (
                        <Button
                            render={<Link href={`/products/${record.uuid}/edit`} />}
                            nativeButton={false}
                        >
                            <Pencil className="size-4" aria-hidden="true" />
                            Edit
                        </Button>
                    ) : null}
                    {canRestore && deleted ? (
                        <Button
                            type="button"
                            onClick={restore}
                            disabled={restorePending}
                            aria-busy={restorePending || undefined}
                        >
                            {restorePending ? (
                                <Loader2
                                    className="size-4 animate-spin motion-reduce:animate-none"
                                    aria-hidden="true"
                                />
                            ) : (
                                <RotateCcw className="size-4" aria-hidden="true" />
                            )}
                            {restorePending ? 'Restoring…' : 'Restore'}
                        </Button>
                    ) : null}
                    {canDelete && !deleted ? (
                        <Button type="button" variant="destructive" onClick={askDelete}>
                            <Trash2 className="size-4" aria-hidden="true" />
                            Delete
                        </Button>
                    ) : null}
                </div>

                <FormAlert message={actionError} />

                <section
                    ref={detailsRef}
                    tabIndex={-1}
                    aria-labelledby={headingId}
                    className="rounded-xl transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
                >
                    <Card>
                        <CardHeader>
                            <CardTitle id={headingId} className="flex flex-wrap items-center gap-2">
                                Details
                                {deleted ? <Tag variant="destructive">Deleted</Tag> : null}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid gap-5 sm:grid-cols-2">
                                <Detail label="Category">{record.category_name}</Detail>
                                <Detail label="Price">
                                    <Price value={record.price} />
                                </Detail>
                                <Detail label="Unit">{record.unit ?? <NotSet />}</Detail>
                                <Detail label="Order position">
                                    {record.order_position ?? <NotSet />}
                                </Detail>
                                <Detail label="Description" wide>
                                    {record.product_description ?? <NotSet />}
                                </Detail>
                                <Detail label="Created">
                                    {formatDateTime(record.created_at) || <NotSet />}
                                </Detail>
                                <Detail label="Updated">
                                    {formatDateTime(record.updated_at) || <NotSet />}
                                </Detail>
                                {deleted ? (
                                    <Detail label="Deleted on">
                                        {formatDateTime(record.deleted_at) || <NotSet />}
                                    </Detail>
                                ) : null}
                            </dl>
                        </CardContent>
                    </Card>
                </section>
            </div>

            <CrudDialog
                open={deleteOpen}
                onOpenChange={(open) => {
                    if (!open && !deletePending) {
                        setDeleteOpen(false);
                    }
                }}
                title="Delete product?"
                description="The product is soft-deleted and can be restored later."
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={deletePending}
                error={deleteError}
                finalFocus={wasDeleted ? detailsRef : undefined}
                onConfirm={confirmDelete}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">{name}</p>
            </CrudDialog>
        </AppLayout>
    );
}

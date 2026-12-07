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
import PortfolioGallery from '@/Modules/Portfolios/components/PortfolioGallery';

interface Props {
    portfolio: Modules.Portfolios.Data.PortfolioDetailData;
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

export default function PortfoliosShow({ portfolio, canUpdate, canDelete, canRestore }: Props) {
    const record = portfolio.data;
    const name = record.title;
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
        router.delete(`/portfolios/${record.uuid}`, {
            preserveScroll: true,
            ...interruptibleWriteHandlers(
                setDeleteError,
                'The portfolio could not be deleted. Try again.',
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
            `/portfolios/${record.uuid}/restore`,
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
                        render={<Link href="/portfolios" />}
                        nativeButton={false}
                        variant="outline"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Portfolios
                    </Button>
                    {canUpdate && !deleted ? (
                        <Button
                            render={<Link href={`/portfolios/${record.uuid}/edit`} />}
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
                                <Tag variant={record.status === 'active' ? 'success' : 'outline'}>
                                    <span className="capitalize">{record.status}</span>
                                </Tag>
                                {deleted ? <Tag variant="destructive">Deleted</Tag> : null}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid gap-5 sm:grid-cols-2">
                                <Detail label="Project type">
                                    {record.project_type_title ?? <NotSet />}
                                </Detail>
                                <Detail label="Images">{record.images_count}</Detail>
                                <Detail label="Description" wide>
                                    {record.description ?? <NotSet />}
                                </Detail>
                                <Detail label="Added by">{record.created_by ?? <NotSet />}</Detail>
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

                <Card>
                    <CardHeader>
                        <CardTitle>Gallery</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <PortfolioGallery images={portfolio.images} title={name} />
                    </CardContent>
                </Card>
            </div>

            <CrudDialog
                open={deleteOpen}
                onOpenChange={(open) => {
                    if (!open && !deletePending) {
                        setDeleteOpen(false);
                    }
                }}
                title="Delete portfolio?"
                description="The portfolio is soft-deleted with its images and can be restored later."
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

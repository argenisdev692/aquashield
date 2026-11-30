import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    CalendarClock,
    Download,
    Eye,
    FileText,
    Plus,
    RotateCcw,
    Sparkles,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/date';
import {
    filterStatusOptions,
    statusLabel,
    statusVariant,
} from '@/Modules/SocialMedia/schemas/socialMedia';
import { useSocialMediaExport } from '@/Modules/SocialMedia/hooks/useSocialMediaStudio';
import SelectField from '@/Components/Forms/SelectField';

type ContentRow = Modules.SocialMedia.Application.DTOs.SocialMediaContentListItemData;

type SocialMediaIndexProps = {
    content: Illuminate.LengthAwarePaginator<number, ContentRow>;
    filters: Modules.SocialMedia.Application.DTOs.SocialMediaContentFilterData;
    canCreate: boolean;
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
    canPublish: boolean;
};

type PendingAction = 'publish' | 'delete' | 'restore' | null;

export default function SocialMediaIndex() {
    const page = usePage<SocialMediaIndexProps>();
    const { content, filters, canCreate, canUpdate, canDelete, canRestore, canPublish } =
        page.props;
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [target, setTarget] = useState<ContentRow | null>(null);
    const [action, setAction] = useState<PendingAction>(null);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const exporter = useSocialMediaExport();

    const visit = (params: Record<string, string | number> = {}): void => {
        router.get('/social-media', params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const applyFilters = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        visit({
            ...(search.trim() === '' ? {} : { search: search.trim() }),
            ...(status === '' ? {} : { status }),
        });
    };

    const openAction = (row: ContentRow, next: PendingAction): void => {
        setError(null);
        setTarget(row);
        setAction(next);
    };

    const closeDialog = (): void => {
        if (pending) {
            return;
        }

        setTarget(null);
        setAction(null);
        setError(null);
    };

    const confirmAction = (): void => {
        if (target === null || action === null || pending) {
            return;
        }

        setPending(true);
        setError(null);

        const url =
            action === 'publish'
                ? `/social-media/${target.uuid}/publish`
                : action === 'restore'
                  ? `/social-media/${target.uuid}/restore`
                  : `/social-media/${target.uuid}`;

        const options = {
            preserveScroll: true,
            onError: (errors: Record<string, string>) =>
                setError(Object.values(errors)[0] ?? 'The action could not be completed.'),
            onSuccess: () => {
                setTarget(null);
                setAction(null);
            },
            onFinish: () => setPending(false),
        };

        if (action === 'publish') {
            router.post(url, { confirm: true }, options);
        } else if (action === 'restore') {
            router.post(url, {}, options);
        } else {
            router.delete(url, options);
        }
    };

    const dialogCopy =
        action === 'publish'
            ? {
                  title: `Publish “${target?.topic ?? 'this package'}”?`,
                  description:
                      'Publishing makes the package publicly visible. Confirm that the copy, artwork and CTA were reviewed.',
                  confirm: 'Publish',
                  variant: 'default' as const,
              }
            : action === 'restore'
              ? {
                    title: `Restore “${target?.topic ?? 'this package'}”?`,
                    description: 'The package returns to the active list with its previous status.',
                    confirm: 'Restore',
                    variant: 'default' as const,
                }
              : {
                    title: `Suspend “${target?.topic ?? 'this package'}”?`,
                    description:
                        'The package is soft-deleted and removed from the public feed. It can be restored later.',
                    confirm: 'Suspend',
                    variant: 'destructive' as const,
                };

    return (
        <AppLayout
            title="Social media"
            subtitle="AI-born content packages with an independent quality gate. Review, schedule and publish from here."
            actions={
                canCreate ? (
                    <Button
                        render={<Link href="/social-media/create" />}
                        nativeButton={false}
                        size="header"
                    >
                        <Sparkles className="size-4" aria-hidden="true" />
                        New content
                    </Button>
                ) : undefined
            }
        >
            <Head title="Social media" />

            <div className="flex flex-col gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle>Find a package</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={applyFilters}
                            className="grid gap-3 md:grid-cols-[minmax(0,1fr)_14rem_auto]"
                        >
                            <Input
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Search topic or headline…"
                                aria-label="Search social media content"
                            />
                            <SelectField
                                label="Status"
                                name="status"
                                value={status === '' ? null : status}
                                onChange={(value) => setStatus(value ?? '')}
                                options={filterStatusOptions.map((option) => ({
                                    value: option.value,
                                    label: option.label,
                                }))}
                                placeholder="Any status"
                            />
                            <div className="flex items-end gap-2">
                                <Button type="submit" variant="outline">
                                    Filter
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() => {
                                        setSearch('');
                                        setStatus('');
                                        visit();
                                    }}
                                >
                                    Clear
                                </Button>
                            </div>
                        </form>

                        <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-aq-content-line pt-3">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={exporter.queue.isPending}
                                onClick={() =>
                                    exporter.queue.mutate({
                                        search,
                                        status,
                                    })
                                }
                            >
                                <FileText className="size-3.5" aria-hidden="true" />
                                {exporter.queue.isPending ? 'Queueing…' : 'Queue PDF'}
                            </Button>

                            {exporter.queue.error !== null ? (
                                <p role="alert" className="text-xs text-aq-danger-strong">
                                    {exporter.queue.error.message}
                                </p>
                            ) : null}

                            {exporter.status.data !== undefined ? (
                                <div className="flex flex-wrap items-center gap-2">
                                    <Tag
                                        variant={
                                            exporter.status.data.status === 'completed'
                                                ? 'success'
                                                : exporter.status.data.status === 'failed'
                                                  ? 'destructive'
                                                  : 'default'
                                        }
                                    >
                                        PDF {exporter.status.data.status}
                                    </Tag>

                                    {exporter.status.data.download_url !== null ? (
                                        <Button
                                            render={
                                                <a
                                                    href={exporter.status.data.download_url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                />
                                            }
                                            nativeButton={false}
                                            size="sm"
                                            variant="outline"
                                        >
                                            <Download className="size-3.5" aria-hidden="true" />
                                            Download PDF
                                        </Button>
                                    ) : null}

                                    {exporter.status.data.error !== null ? (
                                        <p role="alert" className="text-xs text-aq-danger-strong">
                                            {exporter.status.data.error}
                                        </p>
                                    ) : null}
                                </div>
                            ) : null}
                        </div>
                    </CardContent>
                </Card>

                {content.data.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-3 py-12 text-center">
                            <Sparkles className="size-8 text-aq-accent" aria-hidden="true" />
                            <p className="font-medium text-surface-900 dark:text-surface-0">
                                No social media packages match this view.
                            </p>
                            <p className="max-w-prose text-sm text-surface-600 dark:text-surface-300">
                                Generate the first package from an idea, or clear the filters to see
                                the existing content.
                            </p>
                            {canCreate ? (
                                <Button
                                    render={<Link href="/social-media/create" />}
                                    nativeButton={false}
                                >
                                    <Plus className="size-4" aria-hidden="true" />
                                    Create content
                                </Button>
                            ) : null}
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {content.data.map((row) => (
                            <Card key={row.uuid} className="flex flex-col">
                                <CardHeader className="gap-2">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Tag
                                            variant={
                                                row.is_suspended
                                                    ? 'destructive'
                                                    : statusVariant(row.status)
                                            }
                                        >
                                            {row.is_suspended
                                                ? 'Suspended'
                                                : statusLabel(row.status)}
                                        </Tag>
                                        {row.quality_warning && !row.is_suspended ? (
                                            <Tag variant="warning">Quality warning</Tag>
                                        ) : null}
                                        <span className="text-xs text-surface-500 dark:text-surface-400">
                                            {row.funnel_stage.toUpperCase()} · {row.language}
                                        </span>
                                    </div>
                                    <CardTitle className="line-clamp-3 text-base">
                                        {row.topic}
                                    </CardTitle>
                                    <p className="text-xs text-surface-500 dark:text-surface-400">
                                        {row.overall_score_avg === null
                                            ? 'Not scored yet'
                                            : `Score ${row.overall_score_avg}/100`}
                                        {row.author_name !== null ? ` · ${row.author_name}` : ''}
                                    </p>
                                </CardHeader>
                                <CardContent className="mt-auto flex flex-col gap-3">
                                    <div className="flex items-center gap-2 text-xs text-surface-500 dark:text-surface-400">
                                        <CalendarClock className="size-3.5" aria-hidden="true" />
                                        {row.published_at !== null
                                            ? `Published ${formatDateTime(row.published_at)}`
                                            : row.scheduled_at !== null
                                              ? `Scheduled ${formatDateTime(row.scheduled_at)}`
                                              : `Created ${formatDateTime(row.created_at)}`}
                                    </div>

                                    <div className="flex flex-wrap gap-2">
                                        {canUpdate && !row.is_suspended ? (
                                            <Button
                                                render={
                                                    <Link href={`/social-media/${row.uuid}/edit`} />
                                                }
                                                nativeButton={false}
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Eye className="size-3.5" aria-hidden="true" />
                                                Review
                                            </Button>
                                        ) : null}

                                        {canPublish &&
                                        !row.is_suspended &&
                                        (row.status === 'ready' ||
                                            row.status === 'needs_review') ? (
                                            <Button
                                                type="button"
                                                size="sm"
                                                onClick={() => openAction(row, 'publish')}
                                            >
                                                Publish
                                            </Button>
                                        ) : null}

                                        {canRestore && row.is_suspended ? (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() => openAction(row, 'restore')}
                                            >
                                                <RotateCcw
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                                Restore
                                            </Button>
                                        ) : null}

                                        {canDelete && !row.is_suspended ? (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="destructive"
                                                onClick={() => openAction(row, 'delete')}
                                            >
                                                <Trash2 className="size-3.5" aria-hidden="true" />
                                                Suspend
                                            </Button>
                                        ) : null}
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}

                {content.meta.last_page > 1 ? (
                    <div className="flex items-center justify-between gap-3">
                        <p className="text-sm text-surface-600 dark:text-surface-300">
                            Page {content.meta.current_page} of {content.meta.last_page} ·{' '}
                            {content.meta.total} packages
                        </p>
                        <div className="flex gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={content.meta.current_page <= 1}
                                onClick={() =>
                                    visit({
                                        page: content.meta.current_page - 1,
                                        ...(search.trim() === '' ? {} : { search: search.trim() }),
                                        ...(status === '' ? {} : { status }),
                                    })
                                }
                            >
                                Previous
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={content.meta.current_page >= content.meta.last_page}
                                onClick={() =>
                                    visit({
                                        page: content.meta.current_page + 1,
                                        ...(search.trim() === '' ? {} : { search: search.trim() }),
                                        ...(status === '' ? {} : { status }),
                                    })
                                }
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                ) : null}
            </div>

            <CrudDialog
                open={target !== null && action !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        closeDialog();
                    }
                }}
                title={dialogCopy.title}
                description={dialogCopy.description}
                confirmLabel={dialogCopy.confirm}
                confirmVariant={dialogCopy.variant}
                onConfirm={confirmAction}
                loading={pending}
                error={error}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    The action is recorded in the social media audit log.
                </p>
            </CrudDialog>
        </AppLayout>
    );
}

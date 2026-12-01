import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    CalendarClock,
    Download,
    Eye,
    FileText,
    Plus,
    RefreshCw,
    RotateCcw,
    Sparkles,
    Trash2,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import DateField from '@/Components/Forms/DateField';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/date';
import { downloadFile, HttpRequestError } from '@/lib/http';
import { httpErrorCopy, NETWORK_ERROR_COPY } from '@/lib/inertia-errors';
import {
    filterStatusOptions,
    statusLabel,
    statusVariant,
} from '@/Modules/SocialMedia/schemas/socialMedia';
import { useSocialMediaExport } from '@/Modules/SocialMedia/hooks/useSocialMediaExport';
import { useSocialMediaList } from '@/Modules/SocialMedia/hooks/useSocialMediaList';
import SelectField from '@/Components/Forms/SelectField';

type ContentRow = Modules.SocialMedia.Application.DTOs.SocialMediaContentListItemData;

type SocialMediaIndexProps = {
    content: Modules.SocialMedia.Application.DTOs.SocialMediaContentCollectionData;
    canCreate: boolean;
    canView: boolean;
    canDelete: boolean;
    canRestore: boolean;
    canPublish: boolean;
    canExport: boolean;
    canBulkDelete: boolean;
    canBulkRestore: boolean;
};

type PendingAction = 'publish' | 'delete' | 'restore' | null;
type BulkAction = 'delete' | 'restore' | null;
type DownloadFormat = 'csv' | 'xlsx';

export default function SocialMediaIndex() {
    const page = usePage<SocialMediaIndexProps>();
    const {
        content,
        canCreate,
        canView,
        canDelete,
        canRestore,
        canPublish,
        canExport,
        canBulkDelete,
        canBulkRestore,
    } = page.props;
    const list = useSocialMediaList();
    const [search, setSearch] = useState(list.filters.search);
    const [status, setStatus] = useState(list.filters.status);
    const [dateFrom, setDateFrom] = useState(list.filters.dateFrom);
    const [dateTo, setDateTo] = useState(list.filters.dateTo);
    const [filterError, setFilterError] = useState<string | null>(null);
    const [target, setTarget] = useState<ContentRow | null>(null);
    const [action, setAction] = useState<PendingAction>(null);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [selectedUuids, setSelectedUuids] = useState<string[]>([]);
    const [bulkAction, setBulkAction] = useState<BulkAction>(null);
    const [bulkPending, setBulkPending] = useState(false);
    const [bulkError, setBulkError] = useState<string | null>(null);
    const [downloading, setDownloading] = useState<DownloadFormat | null>(null);
    const [downloadError, setDownloadError] = useState<string | null>(null);
    const downloadAbort = useRef<AbortController | null>(null);
    const exporter = useSocialMediaExport();
    const exportInFlight =
        exporter.status.data?.status === 'queued' || exporter.status.data?.status === 'processing';
    const exportStatusError =
        exporter.status.error instanceof HttpRequestError
            ? exporter.status.error.message
            : 'The export status could not be refreshed. Check your connection and try again.';
    const canSelectRows = canBulkDelete || canBulkRestore;
    const hasGeneratingRows = content.data.some(
        (row) => row.status === 'generating' && !row.is_suspended,
    );
    const { refresh: refreshList, pending: listPending, error: listError } = list;

    useEffect(() => {
        setSearch(list.filters.search);
        setStatus(list.filters.status);
        setDateFrom(list.filters.dateFrom);
        setDateTo(list.filters.dateTo);
    }, [list.filters.search, list.filters.status, list.filters.dateFrom, list.filters.dateTo]);

    useEffect(() => {
        setSelectedUuids([]);
    }, [
        content.meta.current_page,
        list.filters.search,
        list.filters.status,
        list.filters.dateFrom,
        list.filters.dateTo,
    ]);

    useEffect(() => {
        if (!hasGeneratingRows || listPending || listError !== null) {
            return;
        }

        const interval = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                refreshList();
            }
        }, 15_000);

        return () => window.clearInterval(interval);
    }, [hasGeneratingRows, listPending, listError, refreshList]);

    useEffect(
        () => () => {
            downloadAbort.current?.abort();
        },
        [],
    );

    const applyFilters = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (dateFrom !== '' && dateTo !== '' && dateFrom > dateTo) {
            setFilterError('The start date must be on or before the end date.');

            return;
        }

        setFilterError(null);
        list.applyFilters({ search, status, dateFrom, dateTo });
    };

    const toggleSelected = (uuid: string, checked: boolean): void => {
        setSelectedUuids((current) =>
            checked
                ? current.includes(uuid)
                    ? current
                    : [...current, uuid]
                : current.filter((value) => value !== uuid),
        );
    };

    const confirmBulk = (): void => {
        if (bulkAction === null || selectedUuids.length === 0 || bulkPending) {
            return;
        }

        setBulkPending(true);
        setBulkError(null);

        const url =
            bulkAction === 'delete' ? '/social-media/bulk-delete' : '/social-media/bulk-restore';

        router.post(
            url,
            { uuids: selectedUuids },
            {
                preserveScroll: true,
                onError: (errors: Record<string, string>) =>
                    setBulkError(Object.values(errors)[0] ?? 'The bulk action failed.'),
                onHttpException: (response: { status: number }) => {
                    setBulkError(httpErrorCopy(response.status));

                    return false;
                },
                onNetworkError: () => {
                    setBulkError(NETWORK_ERROR_COPY);

                    return false;
                },
                onSuccess: () => {
                    setBulkAction(null);
                    setSelectedUuids([]);
                },
                onFinish: () => setBulkPending(false),
            },
        );
    };

    const downloadExport = (format: DownloadFormat): void => {
        const params = new URLSearchParams();

        if (list.exportFilters.search !== '') {
            params.set('search', list.exportFilters.search);
        }

        if (list.exportFilters.status !== '') {
            params.set('status', list.exportFilters.status);
        }

        if (list.exportFilters.date_from !== undefined) {
            params.set('date_from', list.exportFilters.date_from);
        }

        if (list.exportFilters.date_to !== undefined) {
            params.set('date_to', list.exportFilters.date_to);
        }

        params.set('format', format);

        downloadAbort.current?.abort();
        const controller = new AbortController();
        downloadAbort.current = controller;
        setDownloadError(null);
        setDownloading(format);

        void downloadFile(`/social-media/export?${params.toString()}`, controller.signal)
            .then(({ blob, filename }) => {
                const url = URL.createObjectURL(blob);
                const anchor = document.createElement('a');
                anchor.href = url;
                anchor.download = filename ?? `social-media.${format}`;
                anchor.rel = 'noopener';
                document.body.append(anchor);
                anchor.click();
                anchor.remove();
                window.setTimeout(() => URL.revokeObjectURL(url), 1_000);
            })
            .catch((cause: unknown) => {
                if (cause instanceof DOMException && cause.name === 'AbortError') {
                    return;
                }

                setDownloadError(
                    cause instanceof HttpRequestError ? cause.message : NETWORK_ERROR_COPY,
                );
            })
            .finally(() => {
                if (downloadAbort.current === controller) {
                    setDownloading(null);
                }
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
            onHttpException: (response: { status: number }) => {
                setError(httpErrorCopy(response.status));

                return false;
            },
            onNetworkError: () => {
                setError(NETWORK_ERROR_COPY);

                return false;
            },
            onSuccess: () => {
                setTarget(null);
                setAction(null);
                setSelectedUuids([]);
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
                        <CardTitle role="heading" aria-level={2}>
                            Find a package
                        </CardTitle>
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
                                disabled={list.pending}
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
                                disabled={list.pending}
                            />
                            <div className="flex flex-wrap items-end gap-2">
                                <Button type="submit" variant="outline" disabled={list.pending}>
                                    Filter
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    disabled={list.pending}
                                    onClick={() => {
                                        setSearch('');
                                        setStatus('');
                                        setDateFrom('');
                                        setDateTo('');
                                        setFilterError(null);
                                        list.clearFilters();
                                    }}
                                >
                                    Clear
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    disabled={list.pending}
                                    onClick={list.refresh}
                                >
                                    <RefreshCw className="size-3.5" aria-hidden="true" />
                                    Refresh
                                </Button>
                            </div>

                            <div className="grid gap-3 sm:grid-cols-2 md:col-span-3">
                                <DateField
                                    label="Created from"
                                    name="date_from"
                                    value={dateFrom === '' ? null : dateFrom}
                                    onChange={(value) => setDateFrom(value ?? '')}
                                    disabled={list.pending}
                                />
                                <DateField
                                    label="Created to"
                                    name="date_to"
                                    value={dateTo === '' ? null : dateTo}
                                    onChange={(value) => setDateTo(value ?? '')}
                                    disabled={list.pending}
                                />
                            </div>
                        </form>

                        {filterError !== null || list.error !== null ? (
                            <p role="alert" className="mt-3 text-sm text-aq-danger-strong">
                                {filterError ?? list.error}
                            </p>
                        ) : null}

                        {canExport ? (
                            <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-aq-content-line pt-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={exporter.queue.isPending || exportInFlight}
                                    onClick={() => exporter.queue.mutate(list.exportFilters)}
                                >
                                    <FileText className="size-3.5" aria-hidden="true" />
                                    {exporter.queue.isPending ? 'Queueing…' : 'Queue PDF'}
                                </Button>

                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={downloading !== null || list.pending}
                                    onClick={() => downloadExport('csv')}
                                >
                                    {downloading === 'csv' ? 'CSV…' : 'CSV'}
                                </Button>

                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={downloading !== null || list.pending}
                                    onClick={() => downloadExport('xlsx')}
                                >
                                    {downloading === 'xlsx' ? 'XLSX…' : 'XLSX'}
                                </Button>

                                {downloadError !== null ? (
                                    <p role="alert" className="text-xs text-aq-danger-strong">
                                        {downloadError}
                                    </p>
                                ) : null}

                                {exporter.queue.error !== null ? (
                                    <p role="alert" className="text-xs text-aq-danger-strong">
                                        {exporter.queue.error.message}
                                    </p>
                                ) : null}

                                <div
                                    role="status"
                                    aria-live="polite"
                                    className="flex flex-wrap items-center gap-2"
                                >
                                    {exporter.status.data !== undefined ? (
                                        <>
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

                                            {exporter.status.data.status === 'completed' ? (
                                                <Button
                                                    render={
                                                        <a
                                                            href={`/social-media/exports/${exporter.status.data.uuid}/download`}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                        />
                                                    }
                                                    nativeButton={false}
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Download
                                                        className="size-3.5"
                                                        aria-hidden="true"
                                                    />
                                                    Download PDF
                                                </Button>
                                            ) : null}

                                            {exporter.status.data.error !== null ? (
                                                <p
                                                    role="alert"
                                                    className="text-xs text-aq-danger-strong"
                                                >
                                                    {exporter.status.data.error}
                                                </p>
                                            ) : null}
                                        </>
                                    ) : null}

                                    {exporter.status.isError ? (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <p
                                                role="alert"
                                                className="text-xs text-aq-danger-strong"
                                            >
                                                {exportStatusError}
                                            </p>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() => void exporter.status.refetch()}
                                            >
                                                Retry
                                            </Button>
                                        </div>
                                    ) : null}
                                </div>
                            </div>
                        ) : null}
                    </CardContent>
                </Card>

                {selectedUuids.length > 0 && canSelectRows ? (
                    <Card>
                        <CardContent className="flex flex-wrap items-center justify-between gap-3 py-3">
                            <p className="text-sm font-medium text-surface-900 dark:text-surface-0">
                                {selectedUuids.length} selected
                            </p>
                            <div className="flex flex-wrap items-center gap-2">
                                {canBulkDelete ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="destructive"
                                        onClick={() => {
                                            setBulkError(null);
                                            setBulkAction('delete');
                                        }}
                                    >
                                        Suspend selected
                                    </Button>
                                ) : null}
                                {canBulkRestore ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => {
                                            setBulkError(null);
                                            setBulkAction('restore');
                                        }}
                                    >
                                        Restore selected
                                    </Button>
                                ) : null}
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => setSelectedUuids([])}
                                >
                                    Clear selection
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                ) : null}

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
                    <div
                        className="grid gap-4 md:grid-cols-2 xl:grid-cols-3"
                        aria-busy={list.pending || undefined}
                    >
                        {content.data.map((row) => (
                            <Card key={row.uuid} className="flex flex-col">
                                {row.cover_image_url !== null ? (
                                    <img
                                        src={row.cover_image_url}
                                        alt={`Cover artwork for ${row.topic}`}
                                        loading="lazy"
                                        decoding="async"
                                        className="aspect-video w-full object-cover"
                                    />
                                ) : (
                                    <div
                                        className="flex aspect-video items-center justify-center bg-surface-100 dark:bg-surface-800"
                                        aria-hidden="true"
                                    >
                                        <Sparkles className="size-6 text-surface-400" />
                                    </div>
                                )}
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
                                        {row.all_scores_pass && !row.is_suspended ? (
                                            <Tag variant="success">Scores passed</Tag>
                                        ) : null}
                                        <span className="text-xs text-surface-500 dark:text-surface-400">
                                            {row.funnel_stage.toUpperCase()} · {row.language}
                                        </span>
                                        {canSelectRows ? (
                                            <Checkbox
                                                className="ml-auto"
                                                checked={selectedUuids.includes(row.uuid)}
                                                onCheckedChange={(checked: boolean) =>
                                                    toggleSelected(row.uuid, checked)
                                                }
                                                aria-label={`Select ${row.topic}`}
                                            />
                                        ) : null}
                                    </div>
                                    <CardTitle
                                        role="heading"
                                        aria-level={3}
                                        title={row.topic}
                                        className="line-clamp-3 text-base"
                                    >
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
                                        {canView && !row.is_suspended ? (
                                            <Button
                                                render={
                                                    <Link href={`/social-media/${row.uuid}/edit`} />
                                                }
                                                nativeButton={false}
                                                size="sm"
                                                variant="outline"
                                                aria-label={`Review ${row.topic}`}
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
                                                aria-label={`Publish ${row.topic}`}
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
                                                aria-label={`Restore ${row.topic}`}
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
                                                aria-label={`Suspend ${row.topic}`}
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
                                disabled={list.pending || content.meta.current_page <= 1}
                                onClick={() => list.setPage(content.meta.current_page - 1)}
                            >
                                Previous
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={
                                    list.pending ||
                                    content.meta.current_page >= content.meta.last_page
                                }
                                onClick={() => list.setPage(content.meta.current_page + 1)}
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                ) : null}
            </div>

            <CrudDialog
                open={bulkAction !== null}
                onOpenChange={(open) => {
                    if (!open && !bulkPending) {
                        setBulkAction(null);
                        setBulkError(null);
                    }
                }}
                title={
                    bulkAction === 'restore'
                        ? `Restore ${selectedUuids.length} packages?`
                        : `Suspend ${selectedUuids.length} packages?`
                }
                description={
                    bulkAction === 'restore'
                        ? 'The selected packages return to the active list with their previous status.'
                        : 'The selected packages are soft-deleted and removed from the public feed. They can be restored later.'
                }
                confirmLabel={bulkAction === 'restore' ? 'Restore selected' : 'Suspend selected'}
                confirmVariant={bulkAction === 'delete' ? 'destructive' : 'default'}
                onConfirm={confirmBulk}
                loading={bulkPending}
                error={bulkError}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    Only rows that match the action are affected.
                </p>
            </CrudDialog>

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

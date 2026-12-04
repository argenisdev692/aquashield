import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowUpRight, Download, FileDown, Plus, RotateCcw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import CrudDialog from '@/Components/DataTable/CrudDialog';
import DataTableRowActions, {
    type DataTableRowAction,
} from '@/Components/DataTable/DataTableRowActions';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/date';
import { httpErrorCopy, NETWORK_ERROR_COPY } from '@/lib/inertia-errors';
import { useKeyedState } from '@/lib/keyed-state';
import CampaignStatusTag from '@/Modules/Campaigns/components/CampaignStatusTag';
import { useCampaignDownloads } from '@/Modules/Campaigns/hooks/useCampaignDownloads';
import { buildCampaignListUrl, type CampaignExportFormat } from '@/Modules/Campaigns/listParams';
import type { CampaignIndexRow } from '@/Modules/Campaigns/types';
import CampaignFilters from './components/CampaignFilters';
import CampaignPager from './components/CampaignPager';

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type Paginator = {
    data: CampaignIndexRow[];
    current_page: number;
    last_page: number;
    total: number;
    links: PaginationLink[];
};

type IndexFilters = {
    search: string | null;
    status: string | null;
};

type IndexProps = {
    campaigns: Paginator;
    filters: IndexFilters;
};

type IndexPageProps = {
    authPermissions?: string[];
};

const linkByLabel = (links: PaginationLink[], label: string): string | null =>
    links.find((link) => link.label.toLowerCase().includes(label))?.url ?? null;

const exportFormats: CampaignExportFormat[] = ['csv', 'xlsx', 'pdf'];

export default function CampaignsIndex({ campaigns, filters }: IndexProps) {
    const page = usePage<IndexPageProps>();
    const search = filters.search ?? '';
    const status = filters.status ?? '';
    const hasFilters = search !== '' || status !== '';

    const permissions = page.props.authPermissions ?? [];
    const canDelete = permissions.includes('DELETE_CAMPAIGNS');
    const canRestore = permissions.includes('RESTORE_CAMPAIGNS');
    const canBulkDelete = permissions.includes('BULK_DELETE_CAMPAIGNS');
    const canBulkRestore = permissions.includes('BULK_RESTORE_CAMPAIGNS');
    const canExport = permissions.includes('EXPORT_CAMPAIGNS');
    const canReport = permissions.includes('VIEW_CAMPAIGNS');

    const [pendingDelete, setPendingDelete] = useState<CampaignIndexRow | null>(null);
    const [deletePending, setDeletePending] = useState(false);
    const [bulkAction, setBulkAction] = useState<'delete' | 'restore' | null>(null);
    const [bulkPending, setBulkPending] = useState(false);
    const [actionError, setActionError] = useState<string | null>(null);
    const downloads = useCampaignDownloads();

    /*
     * Selection is page-scoped: a filter or page change replaces the rows, so
     * an id selected on the previous view must not be sent to a bulk endpoint.
     */
    const [selected, setSelected] = useKeyedState<ReadonlySet<string>>(
        JSON.stringify([campaigns.current_page, filters.search, filters.status]),
        () => new Set(),
    );

    const applyFilters = (patch: { search?: string; status?: string }): void => {
        router.get(
            buildCampaignListUrl(page.url, patch),
            {},
            {
                preserveScroll: true,
                preserveState: true,
            },
        );
    };

    const clearFilters = (): void => {
        applyFilters({ search: '', status: '' });
    };

    const reportFailure = (errors: Record<string, string>): void => {
        setActionError(Object.values(errors)[0] ?? 'The action could not be completed. Try again.');
    };

    const reportHttpFailure = (response: { status: number }): false => {
        setActionError(httpErrorCopy(response.status));

        return false;
    };

    const reportNetworkFailure = (): false => {
        setActionError(NETWORK_ERROR_COPY);

        return false;
    };

    const toggleSelected = (uuid: string, checked: boolean): void => {
        setSelected((current) => {
            const next = new Set(current);

            if (checked) {
                next.add(uuid);
            } else {
                next.delete(uuid);
            }

            return next;
        });
    };

    const deleteCampaign = (): void => {
        if (pendingDelete === null) {
            return;
        }

        setDeletePending(true);
        setActionError(null);

        router.delete(`/campaigns/${pendingDelete.uuid}`, {
            preserveScroll: true,
            onSuccess: () => setPendingDelete(null),
            onError: reportFailure,
            onHttpException: reportHttpFailure,
            onNetworkError: reportNetworkFailure,
            onFinish: () => setDeletePending(false),
        });
    };

    const restoreCampaign = (uuid: string): void => {
        setActionError(null);

        router.post(
            `/campaigns/${uuid}/restore`,
            {},
            {
                preserveScroll: true,
                onError: reportFailure,
                onHttpException: reportHttpFailure,
                onNetworkError: reportNetworkFailure,
            },
        );
    };

    const runBulk = (): void => {
        if (bulkAction === null || selected.size === 0) {
            return;
        }

        setBulkPending(true);
        setActionError(null);

        router.post(
            `/campaigns/${bulkAction === 'delete' ? 'bulk-delete' : 'bulk-restore'}`,
            { uuids: [...selected] },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setBulkAction(null);
                    setSelected(new Set());
                },
                onError: reportFailure,
                onHttpException: reportHttpFailure,
                onNetworkError: reportNetworkFailure,
                onFinish: () => setBulkPending(false),
            },
        );
    };

    const rowActions = (campaign: CampaignIndexRow): DataTableRowAction[] => {
        const actions: DataTableRowAction[] = [];

        if (campaign.deletedAt !== null) {
            if (canRestore) {
                actions.push({
                    label: 'Restore',
                    icon: <RotateCcw className="size-4" />,
                    onClick: () => restoreCampaign(campaign.uuid),
                });
            }
        } else if (canDelete) {
            actions.push({
                label: 'Suspend',
                icon: <Trash2 className="size-4" />,
                destructive: true,
                onClick: () => {
                    setActionError(null);
                    setPendingDelete(campaign);
                },
            });
        }

        if (canReport) {
            actions.push({
                label: 'Download report',
                icon: <FileDown className="size-4" />,
                onClick: () => {
                    if (downloads.pending === null) {
                        downloads.downloadReport(campaign.uuid);
                    }
                },
            });
        }

        return actions;
    };

    return (
        <AppLayout
            title="AI Campaign Studio"
            subtitle="Brief → script → storyboard → assets → video. Every expensive stage waits for your approval."
            actions={
                <div className="flex flex-wrap gap-2">
                    {canExport ? (
                        <DropdownMenu>
                            <DropdownMenuTrigger
                                render={
                                    <Button
                                        variant="outline"
                                        size="header"
                                        aria-label="Export campaigns"
                                    >
                                        <Download className="size-4" aria-hidden="true" />
                                        Export
                                    </Button>
                                }
                            />
                            <DropdownMenuContent align="end">
                                {exportFormats.map((format) => (
                                    <DropdownMenuItem
                                        key={format}
                                        onClick={() =>
                                            downloads.exportCampaigns({ search, status }, format)
                                        }
                                    >
                                        {format.toUpperCase()}
                                    </DropdownMenuItem>
                                ))}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    ) : null}
                    <Button
                        render={<Link href="/campaigns/create" />}
                        nativeButton={false}
                        size="header"
                    >
                        <Plus aria-hidden="true" className="size-4" />
                        New campaign
                    </Button>
                </div>
            }
        >
            <Head title="Campaigns" />

            <div className="flex flex-col gap-4">
                <CampaignFilters
                    search={search}
                    status={status}
                    hasFilters={hasFilters}
                    onApply={applyFilters}
                    onClear={clearFilters}
                />

                {downloads.error !== null ? (
                    <p
                        role="alert"
                        className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                    >
                        {downloads.error}
                    </p>
                ) : null}

                {actionError !== null ? (
                    <p
                        role="alert"
                        className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                    >
                        {actionError}
                    </p>
                ) : null}

                <p className="text-sm text-surface-600 dark:text-surface-300">
                    {campaigns.total} {campaigns.total === 1 ? 'campaign' : 'campaigns'}
                    {hasFilters ? ' match the current view.' : ' in the workspace.'}
                </p>

                {selected.size > 0 ? (
                    <Card>
                        <CardContent className="flex flex-wrap items-center justify-between gap-3 py-3">
                            <p className="text-sm font-medium text-surface-900 dark:text-surface-0">
                                {selected.size} selected
                            </p>
                            <div className="flex flex-wrap gap-2">
                                {canBulkDelete ? (
                                    <Button
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        onClick={() => {
                                            setActionError(null);
                                            setBulkAction('delete');
                                        }}
                                    >
                                        Suspend selected
                                    </Button>
                                ) : null}
                                {canBulkRestore ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => {
                                            setActionError(null);
                                            setBulkAction('restore');
                                        }}
                                    >
                                        Restore selected
                                    </Button>
                                ) : null}
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => setSelected(new Set())}
                                >
                                    Clear
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                ) : null}

                {campaigns.data.length === 0 ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                {hasFilters
                                    ? 'No campaigns match these filters'
                                    : 'No campaigns yet'}
                            </CardTitle>
                            <CardDescription>
                                {hasFilters
                                    ? 'Clear the filters to see the full workspace.'
                                    : 'Start with the Houston storm-damage brief, review the AI script, then approve the assets and the video clips.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {hasFilters ? (
                                <Button type="button" onClick={clearFilters}>
                                    Clear filters
                                </Button>
                            ) : (
                                <Button
                                    render={<Link href="/campaigns/create" />}
                                    nativeButton={false}
                                >
                                    Create the first campaign
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {campaigns.data.map((campaign) => (
                            <Card key={campaign.uuid} className="flex flex-col">
                                {campaign.coverImageUrl ? (
                                    <img
                                        src={campaign.coverImageUrl}
                                        alt=""
                                        loading="lazy"
                                        className="aspect-video w-full object-cover"
                                    />
                                ) : null}
                                <CardHeader className="gap-2">
                                    <div className="flex items-start gap-3">
                                        {canBulkDelete || canBulkRestore ? (
                                            <Checkbox
                                                checked={selected.has(campaign.uuid)}
                                                onCheckedChange={(checked) =>
                                                    toggleSelected(campaign.uuid, checked === true)
                                                }
                                                aria-label={`Select ${campaign.topic}`}
                                                className="mt-1 cursor-pointer"
                                            />
                                        ) : null}
                                        <div className="flex min-w-0 flex-1 items-start justify-between gap-3">
                                            <CardTitle className="text-base leading-snug">
                                                {campaign.topic}
                                            </CardTitle>
                                            <div className="flex shrink-0 flex-wrap items-center justify-end gap-1.5">
                                                <CampaignStatusTag status={campaign.status} />
                                                {campaign.deletedAt !== null ? (
                                                    <Tag variant="destructive">Suspended</Tag>
                                                ) : null}
                                            </div>
                                        </div>
                                    </div>
                                    <CardDescription className="line-clamp-2">
                                        {campaign.headline ?? 'The script is still being prepared.'}
                                    </CardDescription>
                                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-surface-500 dark:text-surface-300">
                                        <span>{campaign.creatorName ?? 'No author'}</span>
                                        {campaign.createdAt ? (
                                            <>
                                                <span aria-hidden="true">·</span>
                                                <span>
                                                    {formatDateTime(campaign.createdAt, 'en-US', {
                                                        dateStyle: 'medium',
                                                    })}
                                                </span>
                                            </>
                                        ) : null}
                                        {campaign.overallScoreAvg !== null ? (
                                            <>
                                                <span aria-hidden="true">·</span>
                                                <span>Score {campaign.overallScoreAvg}</span>
                                            </>
                                        ) : null}
                                        {campaign.qualityWarning ? (
                                            <Tag variant="warning">Quality flagged</Tag>
                                        ) : null}
                                    </div>
                                </CardHeader>
                                <CardContent className="mt-auto flex items-center justify-between gap-2 pt-0">
                                    <div className="flex flex-wrap gap-1.5 text-xs text-surface-500 dark:text-surface-300">
                                        {campaign.funnelStage ? (
                                            <Tag variant="outline">{campaign.funnelStage}</Tag>
                                        ) : null}
                                        {campaign.platform ? (
                                            <Tag variant="outline">{campaign.platform}</Tag>
                                        ) : null}
                                    </div>
                                    <div className="flex items-center gap-1">
                                        <Button
                                            render={
                                                <Link href={`/campaigns/${campaign.uuid}/studio`} />
                                            }
                                            nativeButton={false}
                                            variant="outline"
                                            size="sm"
                                        >
                                            Open studio
                                            <ArrowUpRight aria-hidden="true" className="size-3.5" />
                                        </Button>
                                        <DataTableRowActions
                                            actions={rowActions(campaign)}
                                            label={`Actions for ${campaign.topic}`}
                                        />
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}

                {campaigns.last_page > 1 ? (
                    <CampaignPager
                        currentPage={campaigns.current_page}
                        lastPage={campaigns.last_page}
                        total={campaigns.total}
                        previousUrl={linkByLabel(campaigns.links, 'previous')}
                        nextUrl={linkByLabel(campaigns.links, 'next')}
                    />
                ) : null}
            </div>

            <CrudDialog
                open={pendingDelete !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingDelete(null);
                    }
                }}
                title={`Suspend ${pendingDelete?.topic ?? 'campaign'}?`}
                description="The campaign is hidden from the default list and can be restored from the Suspended filter."
                confirmLabel="Suspend campaign"
                confirmVariant="destructive"
                onConfirm={deleteCampaign}
                loading={deletePending}
                error={actionError}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    The record and its generated media are kept; nothing is deleted from storage.
                </p>
            </CrudDialog>

            <CrudDialog
                open={bulkAction !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setBulkAction(null);
                    }
                }}
                title={
                    bulkAction === 'delete'
                        ? `Suspend ${selected.size} campaigns?`
                        : `Restore ${selected.size} campaigns?`
                }
                description="Only the selected campaigns are affected."
                confirmLabel={bulkAction === 'delete' ? 'Suspend selected' : 'Restore selected'}
                confirmVariant={bulkAction === 'delete' ? 'destructive' : 'default'}
                onConfirm={runBulk}
                loading={bulkPending}
                error={actionError}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    {bulkAction === 'delete'
                        ? 'Suspended campaigns disappear from the default list; their media is kept.'
                        : 'Restored campaigns return to the list in their previous lifecycle state.'}
                </p>
            </CrudDialog>
        </AppLayout>
    );
}

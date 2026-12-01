/**
 * The Studio's client-owned status panel. The page itself is an Inertia visit
 * (campaign, scenes, assets, tasks); this hook polls only the lightweight
 * status endpoint and lets the page reload the full payload when the status
 * changes.
 *
 * Polling is driven by the status the endpoint returns, never by a page prop:
 * queued media work changes the campaign inside the worker, after the request
 * that queued it has already redirected. A gate that reads the prop would never
 * start polling for exactly those flows (assets, video, assembly).
 */
import { queryOptions, useQuery, useQueryClient } from '@tanstack/react-query';
import { requestJson } from '@/lib/http';
import type { CampaignStatus } from '../types';

export type CampaignStatusSnapshot = {
    status: CampaignStatus;
    qualityWarning: boolean;
};

/**
 * A worker is running, or about to start, for these statuses. `pending` is
 * included on purpose: the job transitions to `*_generating` a moment later,
 * and the gap between the two is the most common state a user sees after
 * clicking.
 */
const IN_FLIGHT_STATUSES: ReadonlySet<CampaignStatus> = new Set([
    'script_generating',
    'assets_generating',
    'video_generation_pending',
    'video_generating',
    'assembly_pending',
    'assembling',
]);

export const CAMPAIGN_STATUS_ACTIVE_POLL_INTERVAL_MS = 5_000;
export const CAMPAIGN_STATUS_POLL_INTERVAL_MS = 15_000;

/**
 * Slow heartbeat for every non-running status, so a worker that started after
 * the page loaded (or an action from another tab) is still noticed. Stop
 * completely on a transport error: an expired session or a 429 must not be
 * retried forever against the endpoint that is already refusing us.
 */
export const campaignStatusPollInterval = (
    status: CampaignStatus,
    hasError: boolean,
): number | false => {
    if (hasError) {
        return false;
    }

    return IN_FLIGHT_STATUSES.has(status)
        ? CAMPAIGN_STATUS_ACTIVE_POLL_INTERVAL_MS
        : CAMPAIGN_STATUS_POLL_INTERVAL_MS;
};

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null;

const unwrap = (payload: unknown): unknown =>
    isRecord(payload) && 'data' in payload ? payload.data : payload;

export const campaignStatusQuery = (uuid: string, initialStatus: CampaignStatus) =>
    queryOptions({
        queryKey: ['campaigns', 'status', uuid],
        queryFn: async ({ signal }): Promise<CampaignStatusSnapshot> => {
            const data = unwrap(await requestJson(`/campaigns/ai/${uuid}/status`, { signal }));

            if (!isRecord(data) || typeof data.status !== 'string') {
                throw new Error('The campaign status payload is not readable.');
            }

            return {
                status: data.status as CampaignStatus,
                qualityWarning: data.qualityWarning === true,
            };
        },
        initialData: { status: initialStatus, qualityWarning: false },
        staleTime: 0,
        gcTime: 30_000,
        retry: 1,
    });

export function useCampaignStatus(
    uuid: string,
    initialStatus: CampaignStatus,
): CampaignStatusSnapshot {
    const query = useQuery({
        ...campaignStatusQuery(uuid, initialStatus),
        refetchInterval: (query) =>
            campaignStatusPollInterval(
                query.state.data?.status ?? initialStatus,
                query.state.error !== null,
            ),
        refetchIntervalInBackground: false,
    });

    return query.data;
}

/**
 * The Studio's actions are Inertia visits, not TanStack mutations, so the page
 * calls this after a visit to refresh the status panel immediately. The cache
 * import stays in the module hook: pages never touch `@tanstack` directly.
 */
export function useRefreshCampaignStatus(uuid: string): () => void {
    const queryClient = useQueryClient();

    return () => {
        void queryClient.invalidateQueries({ queryKey: ['campaigns', 'status', uuid] });
    };
}

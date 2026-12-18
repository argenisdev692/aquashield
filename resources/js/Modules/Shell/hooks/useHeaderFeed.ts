/**
 * A polled "what is waiting" feed for the app shell. The shell outlives page
 * visits, so this is server state owned by TanStack Query rather than a prop.
 * The polling policy lives here once; each module owns its key and endpoint.
 */
import { usePage } from '@inertiajs/react';
import { useQuery } from '@tanstack/react-query';
import { requestJson } from '@/lib/http';

export const HEADER_FEED_POLL_INTERVAL_MS = 60_000;

export interface HeaderFeed<TItem> {
    count: number;
    latest: TItem[];
}

export interface HeaderFeedOptions {
    key: readonly string[];
    url: string;
    /** Without it nothing is requested and the feed reads empty. */
    permission: string;
}

interface FeedQueryOptions<TItem> extends HeaderFeedOptions {
    /** Narrows one row of the payload; a row it rejects fails the whole read. */
    isItem: (value: unknown) => value is TItem;
}

const isFeed = (value: unknown): value is HeaderFeed<unknown> =>
    typeof value === 'object' &&
    value !== null &&
    'count' in value &&
    typeof value.count === 'number' &&
    'latest' in value &&
    Array.isArray(value.latest);

export function useHeaderFeed<TItem>({ key, url, permission, isItem }: FeedQueryOptions<TItem>) {
    const page = usePage();
    const allowed = (page.props.authPermissions ?? []).includes(permission);

    const query = useQuery({
        queryKey: key,
        queryFn: async ({ signal }): Promise<HeaderFeed<TItem>> => {
            const payload = await requestJson(url, { signal });

            if (!isFeed(payload) || !payload.latest.every(isItem)) {
                throw new Error('The header feed payload is not readable.');
            }

            return { count: payload.count, latest: payload.latest };
        },
        staleTime: 30_000,
        gcTime: 300_000,
        enabled: allowed,
        // A hidden tab does not poll (`refetchIntervalInBackground` is false by
        // default). A refusal (session, permission, throttle) would only repeat
        // itself, so a failed feed stops asking until something refetches it.
        refetchInterval: (current) =>
            current.state.status === 'error' ? false : HEADER_FEED_POLL_INTERVAL_MS,
    });

    return {
        allowed,
        count: allowed ? (query.data?.count ?? 0) : 0,
        latest: allowed ? (query.data?.latest ?? []) : [],
    };
}

/**
 * URL-owned state for the SocialMedia card list.
 *
 * The module's server filter contract is top-level (`search`, `status`,
 * `date_from`, `date_to`), so it cannot use `useCrudTable`'s `filter[...]`
 * serialiser directly. This controller keeps the same guarantees the shared
 * kit provides: the URL is the source of truth, filters push history, unrelated
 * params survive pagination, and the export reads exactly the applied filters.
 */
import { router, usePage } from '@inertiajs/react';
import { useCallback, useRef, useState } from 'react';
import { httpErrorCopy, NETWORK_ERROR_COPY } from '@/lib/inertia-errors';
import { useVisitPending, VISIT_TIMEOUT_MS } from '@/lib/visits';
import {
    buildSocialMediaListParams,
    readSocialMediaListFilters,
    socialMediaExportFilters,
    type SocialMediaExportFilters,
    type SocialMediaListFilters,
} from './listParams';

export interface SocialMediaListController {
    filters: SocialMediaListFilters;
    exportFilters: SocialMediaExportFilters;
    pending: boolean;
    error: string | null;
    applyFilters: (values: {
        search: string;
        status: string;
        dateFrom: string;
        dateTo: string;
    }) => void;
    clearFilters: () => void;
    setPage: (page: number) => void;
    refresh: () => void;
}

const QUERY_PREFIX = '/social-media';

const paramsFromUrl = (url: string): URLSearchParams => {
    const index = url.indexOf('?');

    return new URLSearchParams(index >= 0 ? url.slice(index + 1) : '');
};

const targetUrl = (params: URLSearchParams): string => {
    const query = params.toString();

    return query === '' ? QUERY_PREFIX : `${QUERY_PREFIX}?${query}`;
};

export function useSocialMediaList(): SocialMediaListController {
    const { url } = usePage();
    const params = paramsFromUrl(url);
    const filters = readSocialMediaListFilters(params);
    const [error, setError] = useState<string | null>(null);
    const pending = useVisitPending();
    const requestId = useRef(0);

    const visit = (next: URLSearchParams): void => {
        const id = ++requestId.current;
        setError(null);

        let watchdog: number | null = null;
        let timedOut = false;

        router.visit(targetUrl(next), {
            preserveState: true,
            preserveScroll: true,
            onCancelToken: (token) => {
                watchdog = window.setTimeout(() => {
                    timedOut = true;
                    token.cancel();
                }, VISIT_TIMEOUT_MS);
            },
            onCancel: () => {
                if (timedOut && requestId.current === id) {
                    setError(
                        'The request is taking too long. Check your connection and try again.',
                    );
                }
            },
            onHttpException: (response) => {
                if (requestId.current === id) {
                    setError(httpErrorCopy(response.status));
                }

                return false;
            },
            onNetworkError: () => {
                if (requestId.current === id) {
                    setError(NETWORK_ERROR_COPY);
                }

                return false;
            },
            onError: (errors) => {
                if (requestId.current === id) {
                    setError(Object.values(errors)[0] ?? 'The table could not be updated.');
                }
            },
            onSuccess: () => {
                if (requestId.current === id) {
                    setError(null);
                }
            },
            onFinish: () => {
                if (watchdog !== null) {
                    window.clearTimeout(watchdog);
                }
            },
        });
    };

    const refresh = useCallback((): void => {
        requestId.current += 1;
        setError(null);
        router.reload({
            only: ['content'],
            onHttpException: (response) => {
                setError(httpErrorCopy(response.status));

                return false;
            },
            onNetworkError: () => {
                setError(NETWORK_ERROR_COPY);

                return false;
            },
        });
    }, []);

    return {
        filters,
        exportFilters: socialMediaExportFilters(params),
        pending,
        error,
        applyFilters: ({ search, status, dateFrom, dateTo }) => {
            visit(
                buildSocialMediaListParams(params, {
                    search,
                    status,
                    dateFrom,
                    dateTo,
                    resetPage: true,
                }),
            );
        },
        clearFilters: () => {
            visit(buildSocialMediaListParams(params, { clearFilters: true }));
        },
        setPage: (nextPage) => {
            visit(buildSocialMediaListParams(params, { page: nextPage }));
        },
        refresh,
    };
}

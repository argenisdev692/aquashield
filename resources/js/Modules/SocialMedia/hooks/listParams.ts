/**
 * Pure URL-state helpers for the SocialMedia card list.
 *
 * The server reads top-level filter keys rather than `filter[...]`, so these
 * helpers are the module's equivalent of the shared table serialiser.
 */
export interface SocialMediaListFilters {
    search: string;
    status: string;
    dateFrom: string;
    dateTo: string;
    page: number;
}

export interface SocialMediaExportFilters {
    search: string;
    status: string;
    date_from?: string;
    date_to?: string;
}

interface ListPatch {
    search?: string;
    status?: string;
    dateFrom?: string;
    dateTo?: string;
    page?: number;
    resetPage?: boolean;
    clearFilters?: boolean;
}

export function readSocialMediaListFilters(params: URLSearchParams): SocialMediaListFilters {
    const page = Number.parseInt(params.get('page') ?? '1', 10);

    return {
        search: params.get('search') ?? '',
        status: params.get('status') ?? '',
        dateFrom: params.get('date_from') ?? '',
        dateTo: params.get('date_to') ?? '',
        page: Number.isFinite(page) && page > 0 ? page : 1,
    };
}

/**
 * Merge one list change into the existing query string. Everything the server
 * understands but the card toolbar does not render (`date_from`, `date_to`,
 * `per_page`) is preserved unless the change explicitly clears filters.
 */
export function buildSocialMediaListParams(
    current: URLSearchParams,
    patch: ListPatch,
): URLSearchParams {
    const next = new URLSearchParams(current.toString());

    if (patch.clearFilters === true) {
        for (const key of ['search', 'status', 'date_from', 'date_to', 'page']) {
            next.delete(key);
        }

        return next;
    }

    if (patch.search !== undefined) {
        const search = patch.search.trim();

        if (search === '') {
            next.delete('search');
        } else {
            next.set('search', search);
        }
    }

    if (patch.status !== undefined) {
        if (patch.status === '') {
            next.delete('status');
        } else {
            next.set('status', patch.status);
        }
    }

    if (patch.dateFrom !== undefined) {
        if (patch.dateFrom === '') {
            next.delete('date_from');
        } else {
            next.set('date_from', patch.dateFrom);
        }
    }

    if (patch.dateTo !== undefined) {
        if (patch.dateTo === '') {
            next.delete('date_to');
        } else {
            next.set('date_to', patch.dateTo);
        }
    }

    if (patch.page !== undefined) {
        if (patch.page <= 1) {
            next.delete('page');
        } else {
            next.set('page', String(patch.page));
        }
    } else if (patch.resetPage === true) {
        next.delete('page');
    }

    return next;
}

export function socialMediaExportFilters(params: URLSearchParams): SocialMediaExportFilters {
    const filters = readSocialMediaListFilters(params);

    return {
        search: filters.search,
        status: filters.status,
        ...(filters.dateFrom === '' ? {} : { date_from: filters.dateFrom }),
        ...(filters.dateTo === '' ? {} : { date_to: filters.dateTo }),
    };
}

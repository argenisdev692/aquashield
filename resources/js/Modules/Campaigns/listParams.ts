/**
 * The campaign list URL is the state. Filters reset the page, preserve params
 * this toolbar does not render (e.g. `per_page`), and clear themselves rather
 * than sending an empty `search=` / `status=`.
 */
export type CampaignListPatch = {
    search?: string | null;
    status?: string | null;
};

export const buildCampaignListUrl = (currentUrl: string, patch: CampaignListPatch): string => {
    const [path, query = ''] = currentUrl.split('?');
    const params = new URLSearchParams(query);
    params.delete('page');

    if (patch.search !== undefined) {
        const search = patch.search?.trim() ?? '';

        if (search === '') {
            params.delete('search');
        } else {
            params.set('search', search);
        }
    }

    if (patch.status !== undefined) {
        if (!patch.status) {
            params.delete('status');
        } else {
            params.set('status', patch.status);
        }
    }

    const next = params.toString();

    return next === '' ? path : `${path}?${next}`;
};

export type CampaignExportFormat = 'csv' | 'xlsx' | 'pdf';

export const campaignExportUrl = (
    filters: { search: string; status: string },
    format: CampaignExportFormat,
): string => {
    const params = new URLSearchParams({ format });

    if (filters.search.trim() !== '') {
        params.set('search', filters.search.trim());
    }

    if (filters.status !== '') {
        params.set('status', filters.status);
    }

    return `/campaigns/export?${params.toString()}`;
};

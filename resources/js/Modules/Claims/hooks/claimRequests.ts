/**
 * The claim screens' JSON requests. Pickers load through the claim's own options
 * endpoint, so whoever files claims needs no access to the other modules.
 */
import { requestJson } from '@/lib/http';
import { claimUrl } from '../definitions';

export type ClaimOptionType =
    | 'customers'
    | 'properties'
    | 'insurance-companies'
    | 'public-companies'
    | 'mortgage-companies'
    | 'assignees'
    | 'public-adjusters'
    | 'type-damages'
    | 'claim-statuses'
    | 'causes-of-loss'
    | 'alliance-companies';

/** The server cuts the term at 150 characters. */
const SEARCH_MAX = 150;

const isOption = (value: unknown): value is Shared.Application.DTOs.SelectOptionData =>
    typeof value === 'object' &&
    value !== null &&
    'value' in value &&
    typeof value.value === 'string' &&
    'label' in value &&
    typeof value.label === 'string';

export async function searchClaimOptions(
    type: ClaimOptionType,
    query: string,
    signal: AbortSignal,
): Promise<Shared.Application.DTOs.SelectOptionData[]> {
    const params = new URLSearchParams();
    const term = query.trim().slice(0, SEARCH_MAX);

    if (term !== '') {
        params.set('search', term);
    }

    const payload = await requestJson(claimUrl(undefined, `/options/${type}?${params}`), {
        signal,
    });

    if (!Array.isArray(payload)) {
        throw new Error('Unexpected option list.');
    }

    return payload.filter(isOption).map((option) => ({ value: option.value, label: option.label }));
}

/** A short-lived link to a claim document (`agreement` or `public-adjuster`). */
export async function claimDocumentUrl(
    uuid: string,
    document: 'agreement' | 'public-adjuster',
    signal?: AbortSignal,
): Promise<string> {
    const payload = await requestJson(claimUrl(uuid, `/${document}/document`), { signal });

    if (
        typeof payload !== 'object' ||
        payload === null ||
        !('url' in payload) ||
        typeof payload.url !== 'string'
    ) {
        throw new Error('Unexpected document link.');
    }

    return payload.url;
}

/**
 * The claim picker of the invoice form. It loads through the invoice's own
 * options endpoint, so whoever bills needs no access to the claim screens.
 */
import { requestJson } from '@/lib/http';
import { invoiceUrl } from '../definitions';

/** The server cuts the term at 150 characters. */
const SEARCH_MAX = 150;

type Option = Shared.Application.DTOs.SelectOptionData;

const isOption = (value: unknown): value is Option =>
    typeof value === 'object' &&
    value !== null &&
    'value' in value &&
    typeof value.value === 'string' &&
    'label' in value &&
    typeof value.label === 'string';

export async function searchInvoiceClaims(query: string, signal: AbortSignal): Promise<Option[]> {
    const params = new URLSearchParams();
    const term = query.trim().slice(0, SEARCH_MAX);

    if (term !== '') {
        params.set('search', term);
    }

    const payload = await requestJson(invoiceUrl(undefined, `/options/claims?${params}`), {
        signal,
    });

    if (!Array.isArray(payload)) {
        throw new Error('Unexpected option list.');
    }

    return payload.filter(isOption);
}

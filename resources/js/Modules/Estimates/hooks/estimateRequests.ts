/**
 * The pickers of the estimate form. They load through the estimate's own options
 * endpoints, so whoever writes estimates needs no access to the other modules.
 */
import { requestJson } from '@/lib/http';
import { estimateUrl } from '../definitions';

/** The server cuts the term at 150 characters. */
const SEARCH_MAX = 150;

type Option = Shared.Application.DTOs.SelectOptionData;
type Product = Modules.Estimates.Data.EstimateProductOptionData;

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null;

const textOrNull = (value: unknown): value is string | null =>
    value === null || typeof value === 'string';

const isOption = (value: unknown): value is Option =>
    isRecord(value) && typeof value.value === 'string' && typeof value.label === 'string';

const isProduct = (value: unknown): value is Product =>
    isRecord(value) &&
    typeof value.uuid === 'string' &&
    typeof value.name === 'string' &&
    textOrNull(value.unit) &&
    textOrNull(value.price) &&
    textOrNull(value.description);

async function search<T>(
    type: 'claims' | 'products',
    query: string,
    signal: AbortSignal,
    guard: (value: unknown) => value is T,
): Promise<T[]> {
    const params = new URLSearchParams();
    const term = query.trim().slice(0, SEARCH_MAX);

    if (term !== '') {
        params.set('search', term);
    }

    const payload = await requestJson(estimateUrl(undefined, `/options/${type}?${params}`), {
        signal,
    });

    if (!Array.isArray(payload)) {
        throw new Error('Unexpected option list.');
    }

    return payload.filter(guard);
}

export const searchEstimateClaims = (query: string, signal: AbortSignal): Promise<Option[]> =>
    search('claims', query, signal, isOption);

export const searchEstimateProducts = (query: string, signal: AbortSignal): Promise<Product[]> =>
    search('products', query, signal, isProduct);

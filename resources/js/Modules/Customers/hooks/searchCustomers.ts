/**
 * The customer picker's one network boundary. Pages and components never call
 * `fetch`: they hand `searchCustomers` to `FilterSelectField`, which debounces
 * the keystrokes, aborts the superseded request and keeps the label cache.
 *
 * This is not a TanStack Query: a picker's results are throwaway (the field owns
 * them while it is open), so a shared cache would only add stale suggestions.
 *
 * The server decides what a label may show. A user who can only edit properties
 * gets the name alone; a user who can list customers also gets the e-mail. Both
 * ends cap the search term, so the client trims it as well.
 */
import type { SelectOption } from '@/Components/Forms';
import { requestJson } from '@/lib/http';

/** The server cuts the term at 150 characters; sending more only wastes the request. */
const SEARCH_MAX = 150;

export const isOption = (value: unknown): value is Shared.Application.DTOs.SelectOptionData =>
    typeof value === 'object' &&
    value !== null &&
    'value' in value &&
    typeof value.value === 'string' &&
    'label' in value &&
    typeof value.label === 'string';

export async function searchCustomers(query: string, signal: AbortSignal): Promise<SelectOption[]> {
    const params = new URLSearchParams();
    const term = query.trim().slice(0, SEARCH_MAX);

    if (term !== '') {
        params.set('search', term);
    }

    const payload = await requestJson(`/customers/options?${params.toString()}`, { signal });

    if (!Array.isArray(payload)) {
        throw new Error('Unexpected customer list.');
    }

    return payload.filter(isOption).map((option) => ({ value: option.value, label: option.label }));
}

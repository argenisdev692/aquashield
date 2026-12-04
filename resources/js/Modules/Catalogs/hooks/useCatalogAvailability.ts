/**
 * Debounced "is this name or phone already used?" check, shared by the create and
 * edit forms of every reference catalogue.
 *
 * The server stays authoritative (FormRequest and unique index). `taken` means a
 * submit would be rejected; `warning` means another record shares the phone and
 * the save is still allowed.
 */
import { useEffect, useState } from 'react';
import { queryOptions, useQuery } from '@tanstack/react-query';
import { requestJson } from '@/lib/http';
import type { CatalogResource } from '../definitions';

const DEBOUNCE_MS = 375;
const MIN_PHONE_DIGITS = 10;

export type CatalogAvailabilityField = 'name' | 'phone';

export interface CatalogFieldAvailability {
    state: 'idle' | 'checking' | 'available' | 'taken' | 'warning' | 'error';
    message: string;
}

type AvailabilityResponse = Shared.Application.DTOs.CatalogAvailabilityData;

const IDLE: CatalogFieldAvailability = { state: 'idle', message: '' };
const CHECKING: CatalogFieldAvailability = { state: 'checking', message: 'Checking…' };
const FAILED: CatalogFieldAvailability = {
    state: 'error',
    message: 'Could not verify availability. Try again.',
};

const isResponse = (value: unknown): value is AvailabilityResponse =>
    typeof value === 'object' &&
    value !== null &&
    'available' in value &&
    typeof value.available === 'boolean' &&
    'blocking' in value &&
    typeof value.blocking === 'boolean' &&
    'message' in value &&
    typeof value.message === 'string';

export const catalogAvailabilityQuery = (
    resource: CatalogResource,
    field: CatalogAvailabilityField,
    value: string,
    ignoreUuid: string | null,
) =>
    queryOptions({
        queryKey: ['catalogs', resource, 'availability', field, value, ignoreUuid] as const,
        queryFn: async ({ signal }): Promise<AvailabilityResponse> => {
            const params = new URLSearchParams({ field, value });

            if (ignoreUuid !== null) {
                params.set('ignore_uuid', ignoreUuid);
            }

            const payload = await requestJson(`/${resource}/availability?${params.toString()}`, {
                signal,
            });

            if (!isResponse(payload)) {
                throw new Error('Unexpected availability response.');
            }

            return payload;
        },
        enabled: value !== '',
        // Colleagues create records too: an answer goes stale quickly.
        staleTime: 10_000,
        gcTime: 60_000,
        refetchOnWindowFocus: false,
        retry: false,
    });

export function useCatalogAvailability(
    resource: CatalogResource,
    field: CatalogAvailabilityField,
    value: string,
    ignoreUuid: string | null = null,
    enabled = true,
): CatalogFieldAvailability {
    const normalized = value.trim();
    const [debounced, setDebounced] = useState(normalized);

    useEffect(() => {
        const timer = window.setTimeout(() => setDebounced(normalized), DEBOUNCE_MS);

        return () => window.clearTimeout(timer);
    }, [normalized]);

    // A half-typed number would only match by accident.
    const relevant =
        enabled &&
        normalized !== '' &&
        (field === 'name' || normalized.replace(/\D/g, '').length >= MIN_PHONE_DIGITS);
    // A debounce that has not caught up would query the previous word.
    const settled = relevant && debounced === normalized;

    const query = useQuery(
        catalogAvailabilityQuery(resource, field, settled ? debounced : '', ignoreUuid),
    );

    if (!settled) {
        return IDLE;
    }

    if (query.isError) {
        return FAILED;
    }

    if (query.data === undefined) {
        return CHECKING;
    }

    if (query.data.available) {
        return { state: 'available', message: query.data.message };
    }

    return { state: query.data.blocking ? 'taken' : 'warning', message: query.data.message };
}

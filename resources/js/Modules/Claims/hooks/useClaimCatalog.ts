/**
 * A short reference list (status, damage type, cause, alliance), shared by the
 * form, the overview card and the review through one cache entry.
 */
import { queryOptions, useQuery } from '@tanstack/react-query';
import { searchClaimOptions, type ClaimOptionType } from './claimRequests';

export const claimCatalogQuery = (type: ClaimOptionType) =>
    queryOptions({
        queryKey: ['claims', 'options', type],
        queryFn: ({ signal }) => searchClaimOptions(type, '', signal),
        staleTime: 5 * 60_000,
        gcTime: 10 * 60_000,
    });

export function useClaimCatalog(type: ClaimOptionType) {
    const query = useQuery(claimCatalogQuery(type));

    return {
        options: query.data ?? [],
        loading: query.isPending,
        failed: query.isError,
        retry: (): void => void query.refetch(),
    };
}

/**
 * SocialMedia queued-export controller.
 *
 * The list page owns the applied filters; this hook only owns the export
 * request, the polling query and its cancellation. It is split from the AI
 * studio so the list does not ship the generation controller.
 */
import {
    queryOptions,
    useMutation,
    useQuery,
    type UseMutationResult,
    type UseQueryResult,
} from '@tanstack/react-query';
import { useState } from 'react';
import { requestJson } from '@/lib/http';
import { POLL_INTERVAL_MS } from './constants';
import { isRecord, unwrapData } from './payload';

export type SocialMediaExport = Modules.SocialMedia.Application.DTOs.SocialMediaExportData;

export interface QueueExportInput {
    search: string;
    status: string;
    date_from?: string;
    date_to?: string;
}

const isExport = (value: unknown): value is SocialMediaExport =>
    isRecord(value) &&
    typeof value.uuid === 'string' &&
    typeof value.status === 'string' &&
    (value.download_url === null || typeof value.download_url === 'string');

const EXPORT_STORAGE_KEY = 'social-media:export-uuid';

const readStoredExportUuid = (): string | null => {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        const stored = window.sessionStorage.getItem(EXPORT_STORAGE_KEY);

        return stored === null || stored === '' ? null : stored;
    } catch {
        return null;
    }
};

const storeExportUuid = (uuid: string | null): void => {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        if (uuid === null) {
            window.sessionStorage.removeItem(EXPORT_STORAGE_KEY);
        } else {
            window.sessionStorage.setItem(EXPORT_STORAGE_KEY, uuid);
        }
    } catch {
        // Private-mode storage can be unavailable; the in-memory state still works.
    }
};

const exportBody = (input: QueueExportInput): Record<string, string> => ({
    ...(input.search.trim() === '' ? {} : { search: input.search.trim() }),
    ...(input.status === '' ? {} : { status: input.status }),
    ...(input.date_from === undefined || input.date_from === ''
        ? {}
        : { date_from: input.date_from }),
    ...(input.date_to === undefined || input.date_to === '' ? {} : { date_to: input.date_to }),
});

const queuePdfExport = async (input: QueueExportInput): Promise<SocialMediaExport> => {
    const data = unwrapData(
        await requestJson('/social-media/exports/pdf', {
            method: 'POST',
            body: exportBody(input),
        }),
    );

    if (!isExport(data)) {
        throw new Error('The export service returned a payload this client cannot read.');
    }

    return data;
};

const fetchExport = async (uuid: string, signal: AbortSignal): Promise<SocialMediaExport> => {
    const data = unwrapData(await requestJson(`/social-media/exports/${uuid}`, { signal }));

    if (!isExport(data)) {
        throw new Error('The export service returned a payload this client cannot read.');
    }

    return data;
};

export const socialMediaExportQuery = (uuid: string | null) =>
    queryOptions({
        queryKey: ['social-media', 'export', uuid],
        enabled: uuid !== null,
        queryFn: async ({ signal }) => {
            if (uuid === null) {
                throw new Error('No export selected.');
            }

            return fetchExport(uuid, signal);
        },
        staleTime: 0,
        gcTime: 300_000,
        retry: 1,
        refetchInterval: (query) => {
            if (query.state.error !== null) {
                return false;
            }

            const exportState = query.state.data;

            return exportState !== undefined &&
                (exportState.status === 'queued' || exportState.status === 'processing')
                ? POLL_INTERVAL_MS
                : false;
        },
    });

export interface SocialMediaExportController {
    queue: UseMutationResult<SocialMediaExport, Error, QueueExportInput>;
    status: UseQueryResult<SocialMediaExport>;
    reset: () => void;
}

export function useSocialMediaExport(): SocialMediaExportController {
    const [exportUuid, setExportUuid] = useState<string | null>(() => readStoredExportUuid());

    const commitExportUuid = (uuid: string | null): void => {
        setExportUuid(uuid);
        storeExportUuid(uuid);
    };

    const queue = useMutation<SocialMediaExport, Error, QueueExportInput>({
        mutationFn: queuePdfExport,
        onSuccess: (exportState) => commitExportUuid(exportState.uuid),
    });
    const status = useQuery(socialMediaExportQuery(exportUuid));

    return {
        queue,
        status,
        reset: () => {
            commitExportUuid(null);
            queue.reset();
        },
    };
}

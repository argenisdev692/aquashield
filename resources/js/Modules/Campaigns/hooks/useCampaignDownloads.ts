import { useEffect, useRef, useState } from 'react';
import { saveDownloadedFile } from '@/lib/download';
import { HttpRequestError, downloadFile } from '@/lib/http';
import { NETWORK_ERROR_COPY } from '@/lib/inertia-errors';
import { campaignExportUrl, type CampaignExportFormat } from '../listParams';

type DownloadKind = 'export' | 'report';

/**
 * Streamed campaign downloads. Network I/O lives here, not in the page; the
 * page only renders `pending` and `error`. One request at a time: starting a
 * second download aborts the first.
 */
export function useCampaignDownloads() {
    const [pending, setPending] = useState<DownloadKind | null>(null);
    const [error, setError] = useState<string | null>(null);
    const abort = useRef<AbortController | null>(null);

    useEffect(
        () => () => {
            abort.current?.abort();
        },
        [],
    );

    const run = (kind: DownloadKind, path: string, fallback: string): void => {
        abort.current?.abort();
        const controller = new AbortController();
        abort.current = controller;
        setError(null);
        setPending(kind);

        void downloadFile(path, controller.signal)
            .then(({ blob, filename }) => saveDownloadedFile(blob, filename, fallback))
            .catch((cause: unknown) => {
                if (cause instanceof DOMException && cause.name === 'AbortError') {
                    return;
                }

                setError(cause instanceof HttpRequestError ? cause.message : NETWORK_ERROR_COPY);
            })
            .finally(() => {
                if (abort.current === controller) {
                    abort.current = null;
                    setPending(null);
                }
            });
    };

    return {
        pending,
        error,
        clearError: () => setError(null),
        exportCampaigns: (
            filters: { search: string; status: string },
            format: CampaignExportFormat,
        ) => run('export', campaignExportUrl(filters, format), `campaigns.${format}`),
        downloadReport: (uuid: string) =>
            run('report', `/campaigns/${uuid}/report`, 'campaign-report.pdf'),
    };
}

/**
 * The PDF of one invoice. A plain link would turn a refusal (a throttle, an
 * expired session, a failed render) into an error page or a broken download, so
 * the bytes are fetched and the reason stays on screen.
 */
import { useRef, useState } from 'react';
import { useAbortOnUnmount } from '@/lib/abort';
import { saveDownloadedFile } from '@/lib/download';
import { downloadFile, HttpRequestError } from '@/lib/http';
import { invoiceUrl } from '../definitions';

const FAILED = 'The PDF could not be downloaded. Check your connection and try again.';

export function useInvoicePdf() {
    const [pending, setPending] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const current = useRef<AbortController | null>(null);

    useAbortOnUnmount(current);

    const download = (uuid: string, number: string): void => {
        if (current.current !== null) {
            return;
        }

        const controller = new AbortController();
        current.current = controller;
        setPending(true);
        setError(null);

        void downloadFile(invoiceUrl(uuid, '/pdf'), controller.signal)
            .then((file) => saveDownloadedFile(file.blob, file.filename, `invoice-${number}.pdf`))
            .catch((cause: unknown) => {
                if (!controller.signal.aborted) {
                    setError(cause instanceof HttpRequestError ? cause.message : FAILED);
                }
            })
            .finally(() => {
                current.current = null;
                setPending(false);
            });
    };

    return { download, pending, error };
}

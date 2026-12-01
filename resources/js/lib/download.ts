/**
 * Save a fetched blob as a download without leaving the SPA. The object URL is
 * revoked after the click; a 1s delay covers Safari, which reads the URL after
 * the click handler returns.
 */
export const saveDownloadedFile = (blob: Blob, filename: string | null, fallback: string): void => {
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = filename ?? fallback;
    anchor.rel = 'noopener';
    document.body.append(anchor);
    anchor.click();
    anchor.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1_000);
};

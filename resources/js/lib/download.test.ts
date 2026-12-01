// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { saveDownloadedFile } from './download';

const createObjectURL = vi.fn<(blob: Blob) => string>();
const revokeObjectURL = vi.fn<(url: string) => void>();
let clickedDownload = '';
let clickedHref = '';

describe('saveDownloadedFile', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        createObjectURL.mockReset();
        revokeObjectURL.mockReset();
        createObjectURL.mockReturnValue('blob:campaign');
        URL.createObjectURL = createObjectURL;
        URL.revokeObjectURL = revokeObjectURL;
        clickedDownload = '';
        clickedHref = '';
        vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (
            this: HTMLAnchorElement,
        ): void {
            clickedDownload = this.download;
            clickedHref = this.href;
        });
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    it('clicks a download anchor and revokes the URL on the next tick', () => {
        saveDownloadedFile(new Blob(['x']), null, 'campaigns.csv');

        expect(clickedDownload).toBe('campaigns.csv');
        expect(clickedHref).toContain('blob:campaign');
        expect(revokeObjectURL).not.toHaveBeenCalled();

        vi.advanceTimersByTime(1_000);

        expect(revokeObjectURL).toHaveBeenCalledWith('blob:campaign');
    });

    it('prefers the server filename when it provides one', () => {
        saveDownloadedFile(new Blob(['x']), 'server-name.pdf', 'fallback.pdf');

        expect(clickedDownload).toBe('server-name.pdf');
    });
});

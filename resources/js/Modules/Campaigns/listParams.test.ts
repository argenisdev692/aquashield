import { describe, expect, it } from 'vitest';
import { buildCampaignListUrl, campaignExportUrl } from './listParams';

describe('campaign list URL state', () => {
    it('resets the page and preserves params the toolbar does not render', () => {
        const url = buildCampaignListUrl('/campaigns?status=failed&per_page=50&page=3', {
            search: ' roof ',
        });

        expect(url).toBe('/campaigns?status=failed&per_page=50&search=roof');
    });

    it('clears a filter instead of sending an empty value', () => {
        expect(buildCampaignListUrl('/campaigns?search=roof&status=failed', { search: '' })).toBe(
            '/campaigns?status=failed',
        );
        expect(buildCampaignListUrl('/campaigns?search=roof&status=failed', { status: '' })).toBe(
            '/campaigns?search=roof',
        );
    });

    it('returns the path alone when the last filter is cleared', () => {
        expect(buildCampaignListUrl('/campaigns?search=roof&page=2', { search: '' })).toBe(
            '/campaigns',
        );
    });

    it('builds the export URL from the same filters without a page', () => {
        expect(campaignExportUrl({ search: ' roof ', status: 'failed' }, 'csv')).toBe(
            '/campaigns/export?format=csv&search=roof&status=failed',
        );
        expect(campaignExportUrl({ search: '', status: '' }, 'pdf')).toBe(
            '/campaigns/export?format=pdf',
        );
    });
});

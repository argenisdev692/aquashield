import { describe, expect, it } from 'vitest';
import {
    buildSocialMediaListParams,
    readSocialMediaListFilters,
    socialMediaExportFilters,
} from './listParams';

describe('SocialMedia list URL state', () => {
    it('preserves params the card toolbar does not render', () => {
        const current = new URLSearchParams(
            'search=old&status=ready&date_from=2026-01-01&date_to=2026-01-31&per_page=50&page=2',
        );

        const next = buildSocialMediaListParams(current, {
            search: ' storm ',
            status: '',
            resetPage: true,
        });

        expect(next.get('search')).toBe('storm');
        expect(next.get('status')).toBeNull();
        expect(next.get('date_from')).toBe('2026-01-01');
        expect(next.get('date_to')).toBe('2026-01-31');
        expect(next.get('per_page')).toBe('50');
        expect(next.get('page')).toBeNull();
    });

    it('keeps the applied filters when only the page changes', () => {
        const current = new URLSearchParams('search=roof&status=ready&date_from=2026-01-01');

        const next = buildSocialMediaListParams(current, { page: 3 });

        expect(next.get('search')).toBe('roof');
        expect(next.get('status')).toBe('ready');
        expect(next.get('date_from')).toBe('2026-01-01');
        expect(next.get('page')).toBe('3');
    });

    it('writes and clears the date range without touching pagination size', () => {
        const current = new URLSearchParams('date_to=2026-01-31&per_page=50');

        const next = buildSocialMediaListParams(current, {
            dateFrom: '2026-01-01',
            dateTo: '',
            resetPage: true,
        });

        expect(next.get('date_from')).toBe('2026-01-01');
        expect(next.get('date_to')).toBeNull();
        expect(next.get('per_page')).toBe('50');
    });

    it('clears filters and pagination but keeps the page size', () => {
        const current = new URLSearchParams(
            'search=roof&status=ready&date_from=2026-01-01&date_to=2026-01-31&per_page=50&page=2',
        );

        const next = buildSocialMediaListParams(current, { clearFilters: true });

        expect(next.toString()).toBe('per_page=50');
    });

    it('reads the applied filters and the export input from the same URL', () => {
        const params = new URLSearchParams(
            'search=roof&status=ready&date_from=2026-01-01&date_to=2026-01-31&page=2',
        );

        expect(readSocialMediaListFilters(params)).toMatchObject({
            search: 'roof',
            status: 'ready',
            dateFrom: '2026-01-01',
            dateTo: '2026-01-31',
            page: 2,
        });

        expect(socialMediaExportFilters(params)).toEqual({
            search: 'roof',
            status: 'ready',
            date_from: '2026-01-01',
            date_to: '2026-01-31',
        });
    });
});

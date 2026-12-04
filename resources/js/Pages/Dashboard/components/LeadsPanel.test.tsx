// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const { requested } = vi.hoisted(() => ({ requested: [] as string[] }));

vi.mock('@/Modules/LeadAppointment/hooks/useLeadsPanel', () => ({
    useLeadsPanel: (params: URLSearchParams) => {
        requested.push(decodeURIComponent(params.toString()));

        return {
            rows: [],
            total: 100,
            isPending: false,
            isFetching: false,
            isPlaceholderData: false,
            isError: false,
            retry: () => undefined,
        };
    },
}));

import LeadsPanel from './LeadsPanel';

afterEach(() => {
    cleanup();
    requested.length = 0;
});

const panel = (rangeFrom: string) => (
    <LeadsPanel
        options={{ statuses: [], sources: [], regions: [] }}
        filters={{}}
        rangeFrom={rangeFrom}
        rangeTo="2026-12-31"
        onFiltersChange={() => undefined}
        canView={false}
        canUpdate={false}
        enabled
    />
);

describe('LeadsPanel paging', () => {
    it('never asks for the old page of a new period', () => {
        const view = render(panel('2026-11-01'));

        fireEvent.click(screen.getByRole('button', { name: 'Next page' }));
        expect(requested.at(-1)).toContain('page=2&');

        requested.length = 0;
        view.rerender(panel('2026-12-01'));

        expect(requested.length).toBeGreaterThan(0);
        expect(requested.filter((query) => /(^|&)page=/.test(query))).toEqual([]);
    });
});

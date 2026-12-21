// @vitest-environment jsdom
import type { ReactNode } from 'react';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';
import { formState, pageProps, submitted } from '@/test/inertiaDouble';

vi.mock('@inertiajs/react', () => import('@/test/inertiaDouble'));

vi.mock('@/Layouts/AppLayout', () => ({
    default: ({ title, children }: { title: string; children: ReactNode }) => (
        <main>
            <h1>{title}</h1>
            {children}
        </main>
    ),
}));

import EstimatesCreate from '@/pages/Estimates/Create';
import EstimatesEdit from '@/pages/Estimates/Edit';
import EstimatesIndex from '@/pages/Estimates/Index';
import EstimatesShow from '@/pages/Estimates/Show';
import { estimateForm, estimatePayload, estimateSchema } from './schemas/estimate';
import {
    hundredths,
    previewTotals,
    type Totals,
    type TotalsLine,
    type TotalsRates,
} from './schemas/totals';
import totalsFixture from '../../../../src/Modules/Estimates/Tests/Fixtures/totals.json';

interface TotalsCase extends TotalsRates {
    name: string;
    lines: TotalsLine[];
    expected: Totals;
}

const totalsCases: TotalsCase[] = totalsFixture;

const summary: Modules.Estimates.Data.EstimateData = {
    uuid: '0192f0c0-0000-7000-8000-000000000001',
    number: 'CLM-100-E1',
    type: 'mitigation',
    status: 'draft',
    parent_uuid: null,
    claim_uuid: '0192f0c0-0000-7000-8000-0000000000c1',
    claim_reference: 'CLM-100',
    claimant: 'Rosa Delgado',
    property_address: '1 Main St, Houston TX',
    total: '184.50',
    net: '149.50',
    created_by: 'Ana Ruiz',
    created_at: '2026-12-20T10:00:00+00:00',
    updated_at: '2026-12-20T10:00:00+00:00',
    deleted_at: null,
};

const detail: Modules.Estimates.Data.EstimateDetailData = {
    summary,
    notes: null,
    scope_sheet_revision: 1,
    overhead_percent: '10.00',
    profit_percent: '10.00',
    tax_percent: '7.00',
    subtotal: '150.00',
    overhead: '15.00',
    profit: '15.00',
    tax: '7.00',
    total: '187.00',
    depreciation: '10.00',
    actual_cash_value: '177.00',
    deductible: '25.00',
    net: '152.00',
    sent_at: null,
    decided_at: null,
    decided_by: null,
    items: [
        {
            uuid: '0192f0c0-0000-7000-8000-0000000000a1',
            product_uuid: null,
            section: 'Kitchen',
            name: 'Drywall',
            description: null,
            unit: 'SF',
            quantity: '100.00',
            unit_price: '1.00',
            amount: '100.00',
            depreciation: '10.00',
            taxable: true,
        },
        {
            uuid: '0192f0c0-0000-7000-8000-0000000000a2',
            product_uuid: null,
            section: null,
            name: 'Labor',
            description: null,
            unit: 'HR',
            quantity: '2.00',
            unit_price: '25.00',
            amount: '50.00',
            depreciation: '0.00',
            taxable: false,
        },
    ],
};

const showProps = {
    estimate: detail,
    canUpdate: false,
    canSend: false,
    canReopen: false,
    canDecide: false,
    canDelete: false,
    canRestore: false,
    canSupplement: false,
    canViewClaim: true,
};

const index = (rows: Modules.Estimates.Data.EstimateData[] = [summary]) => (
    <EstimatesIndex
        estimates={{ data: rows, current_page: 1, per_page: 15, total: rows.length }}
        filters={{
            status: null,
            type: null,
            claim: null,
            createdFrom: null,
            createdTo: null,
            timezone: null,
            search: null,
            trashed: false,
            sort: '-created_at',
            page: 1,
            perPage: 15,
        }}
        canCreate
        canView
        canUpdate
        canDelete
        canRestore
        canBulkDelete
        canBulkRestore
        canExport
    />
);

afterEach(cleanup);

beforeEach(() => {
    vi.clearAllMocks();
    delete pageProps.errors;
    formState.isDirty = false;
});

describe('estimate totals', () => {
    it('rounds half up in cents, the way the server does', () => {
        expect(hundredths('12.5')).toBe(1250);
        expect(hundredths('.05')).toBe(5);
        expect(hundredths('1,000')).toBe(0);

        const totals = previewTotals(
            [
                { quantity: '1.5', unit_price: '0.03', depreciation: '', taxable: true },
                { quantity: '2', unit_price: '25', depreciation: '10', taxable: false },
            ],
            {
                overhead_percent: '10',
                profit_percent: '10',
                tax_percent: '7',
                deductible: '1000',
            },
        );

        expect(totals.subtotal).toBe(5005);
        expect(totals.overhead).toBe(501);
        expect(totals.tax).toBe(0);
        expect(totals.depreciation).toBe(1000);
        expect(totals.net).toBe(0);
    });
});

describe('estimate totals against the server', () => {
    // The same cases `EstimateTotalsTest.php` checks with the server's arithmetic.
    it.each(totalsCases)('agrees on a case that $name', ({ lines, expected, ...rates }) => {
        expect(previewTotals(lines, rates)).toEqual(expected);
    });
});

describe('estimate schema', () => {
    const valid = estimateForm({ estimate: detail });

    it('accepts a stored draft as it is', () => {
        expect(estimateSchema.safeParse(valid).success).toBe(true);
    });

    it('points at the line that is wrong', () => {
        const [first] = valid.items;
        const result = estimateSchema.safeParse({
            ...valid,
            items: [{ ...first, quantity: '0', depreciation: '500' }],
        });

        expect(result.error?.issues.map((issue) => issue.path.join('.'))).toContain(
            'items.0.quantity',
        );
    });

    it('refuses descriptions that are too long to print together', () => {
        const [first] = valid.items;
        const lines = (length: number) =>
            Array.from({ length: 300 }, (_, index) => ({
                ...first,
                key: `line-${index}`,
                description: 'x'.repeat(length),
            }));

        // 300 lines × 333 characters stays under the cap; × 400 goes over it.
        expect(estimateSchema.safeParse({ ...valid, items: lines(333) }).success).toBe(true);
        expect(
            estimateSchema
                .safeParse({ ...valid, items: lines(400) })
                .error?.issues.map((issue) => issue.path.join('.')),
        ).toEqual(['items']);
    });

    it('sends the reviewed version and never the row keys or the claim of a draft', () => {
        const body = estimatePayload(valid, { estimate: detail });

        expect(body).toMatchObject({ updated_at: summary.updated_at, deductible: '25' });
        expect(body).not.toHaveProperty('claim_uuid');
        expect(body.items[0]).not.toHaveProperty('key');
        expect(body.items[1]?.depreciation).toBe('0');
    });

    it('gives a supplement the parent’s rates and no deductible', () => {
        const approved = { ...detail, summary: { ...summary, status: 'approved' } };
        const data = estimateForm({ parent: approved });
        const body = estimatePayload(data, { parentUuid: summary.uuid });

        expect(body).toMatchObject({ parent_uuid: summary.uuid, overhead_percent: '10' });
        expect(body).not.toHaveProperty('deductible');
    });
});

describe('estimate screens', () => {
    it('lists estimates with no structural accessibility violations', async () => {
        const { container } = render(index());

        expect(container.textContent).toContain('1 estimate matches the current view.');
        expect(screen.getByRole('link', { name: 'CLM-100-E1' }).getAttribute('href')).toBe(
            `/estimates/${summary.uuid}`,
        );
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('shows one estimate with no structural accessibility violations', async () => {
        const { container } = render(<EstimatesShow {...showProps} />);

        expect(screen.getByRole('rowheader', { name: 'Kitchen' })).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Approve' })).toBeNull();
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('asks before approving and sends the version on screen', async () => {
        render(
            <EstimatesShow
                {...showProps}
                estimate={{ ...detail, summary: { ...summary, status: 'sent' } }}
                canDecide
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Approve' }));
        expect(submitted).not.toHaveBeenCalled();

        const dialog = await screen.findByRole('dialog');
        const confirm = Array.from(dialog.querySelectorAll('button')).find(
            (button) => button.textContent === 'Approve',
        );
        fireEvent.click(confirm as HTMLButtonElement);

        expect(submitted).toHaveBeenCalledWith(
            `/estimates/${summary.uuid}/approve`,
            { updated_at: summary.updated_at },
            expect.anything(),
        );
    });

    it('links the claim only to someone who may open it', () => {
        const { rerender } = render(<EstimatesShow {...showProps} />);

        expect(screen.getByRole('link', { name: 'CLM-100' }).getAttribute('href')).toBe(
            `/claims/${summary.claim_uuid}`,
        );

        rerender(<EstimatesShow {...showProps} canViewClaim={false} />);

        expect(screen.queryByRole('link', { name: 'CLM-100' })).toBeNull();
        expect(screen.getByText('CLM-100')).toBeTruthy();
    });

    it('reports a failed decision once, inside its dialog', async () => {
        render(
            <EstimatesShow
                {...showProps}
                estimate={{ ...detail, summary: { ...summary, status: 'sent' } }}
                canDecide
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Approve' }));

        const dialog = await screen.findByRole('dialog');
        const confirm = Array.from(dialog.querySelectorAll('button')).find(
            (button) => button.textContent === 'Approve',
        );
        fireEvent.click(confirm as HTMLButtonElement);

        const options = submitted.mock.calls[0]?.[2];

        act(() => {
            options?.onHttpException?.({ status: 429 });
        });

        expect(await screen.findAllByText(/Too many attempts/)).toHaveLength(1);
    });

    it('edits a draft, adds a line and moves focus to it', async () => {
        const { container } = render(<EstimatesEdit estimate={detail} />);

        expect(await a11yViolations(container)).toEqual([]);

        fireEvent.click(screen.getByRole('button', { name: 'Add blank line' }));

        await waitFor(() =>
            expect(document.activeElement?.getAttribute('name')).toBe('items.2.name'),
        );

        fireEvent.click(screen.getByRole('button', { name: 'Remove line 3' }));

        expect(screen.queryByRole('button', { name: 'Remove line 3' })).toBeNull();
    });

    it('keeps focus on the moved line, on a button that still works', async () => {
        render(<EstimatesEdit estimate={detail} />);

        // The pressed button is disabled once the line is first: focus must not fall to <body>.
        fireEvent.click(screen.getByRole('button', { name: 'Move line 2 up' }));

        await waitFor(() =>
            expect(document.activeElement?.getAttribute('aria-label')).toBe('Move line 1 down'),
        );

        // And the other way: the last line cannot go further down.
        fireEvent.click(screen.getByRole('button', { name: 'Move line 1 down' }));

        await waitFor(() =>
            expect(document.activeElement?.getAttribute('aria-label')).toBe('Move line 2 up'),
        );
    });

    it('keeps an incomplete line in the browser and names it', async () => {
        // The double cannot tell a form changed; a clean one has Save disabled.
        formState.isDirty = true;
        render(<EstimatesEdit estimate={detail} />);

        fireEvent.click(screen.getByRole('button', { name: 'Add blank line' }));
        fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));

        expect(await screen.findByRole('button', { name: /line 3 item/i })).toBeTruthy();
        expect(submitted).not.toHaveBeenCalled();
    });

    it('explains why a claim cannot be estimated yet', async () => {
        const { container } = render(<EstimatesCreate claim={null} claimNotReady parent={null} />);

        expect(container.textContent).toContain('register its scope sheet first');
        expect(await a11yViolations(container)).toEqual([]);
    });
});

// @vitest-environment jsdom
import type { ReactNode } from 'react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';
import { pageProps, submitted } from '@/test/inertiaDouble';

vi.mock('@inertiajs/react', () => import('@/test/inertiaDouble'));

vi.mock('@/Layouts/AppLayout', () => ({
    default: ({ title, children }: { title: string; children: ReactNode }) => (
        <main>
            <h1>{title}</h1>
            {children}
        </main>
    ),
}));

import InvoicesCreate from '@/pages/Invoices/Create';
import InvoicesShow from '@/pages/Invoices/Show';
import {
    draftInvoiceForm,
    invoicePayload,
    invoiceSchema,
    invoiceTotals,
    newIdempotencyKey,
    newInvoiceForm,
} from './schemas/invoice';

const source: Modules.Invoices.Data.InvoiceSourceData = {
    claim_uuid: '0192f0c0-0000-7000-8000-0000000000c1',
    claim_reference: 'CLM-100',
    estimate_uuid: '0192f0c0-0000-7000-8000-0000000000e1',
    estimates: [
        {
            uuid: '0192f0c0-0000-7000-8000-0000000000e1',
            number: 'CLM-100-E1',
            type: 'mitigation',
            total: '187.00',
        },
    ],
    bill_to_name: 'Rosa Delgado',
    bill_to_address: '1 Main St, Houston TX',
    bill_to_phone: null,
    bill_to_email: null,
    overhead_percent: '10.00',
    profit_percent: '10.00',
    tax_percent: '7.00',
    items: [
        {
            service_name: 'Drywall',
            description: null,
            unit: 'SF',
            quantity: '100.00',
            rate: '1.00',
            taxable: true,
        },
        {
            service_name: 'Labor',
            description: null,
            unit: 'HR',
            quantity: '2.00',
            rate: '25.00',
            taxable: false,
        },
    ],
};

const detail: Modules.Invoices.Data.InvoiceDetailData = {
    summary: {
        uuid: '0192f0c0-0000-7000-8000-000000000001',
        number: 'INV-0001',
        status: 'sent',
        claim_uuid: source.claim_uuid,
        claim_reference: 'CLM-100',
        bill_to_name: 'Rosa Delgado',
        property_address: '1 Main St, Houston TX',
        estimate_uuid: source.estimate_uuid,
        estimate_number: 'CLM-100-E1',
        invoice_date: '2026-12-21',
        total: '187.00',
        amount_paid: '25.00',
        balance_due: '162.00',
        created_by: 'Ana Ruiz',
        created_at: '2026-12-21T10:00:00+00:00',
        updated_at: '2026-12-21T10:00:00+00:00',
        deleted_at: null,
    },
    bill_to_address: '1 Main St, Houston TX',
    bill_to_phone: null,
    bill_to_email: null,
    claim_number: 'C-9',
    policy_number: 'P-9',
    insurance_company: null,
    date_of_loss: '2026-11-01',
    type_of_loss: 'Water',
    date_received: null,
    date_inspected: null,
    date_entered: null,
    price_list_code: null,
    notes: null,
    overhead_percent: '10.00',
    profit_percent: '10.00',
    tax_percent: '7.00',
    subtotal: '150.00',
    overhead: '15.00',
    profit: '15.00',
    tax: '7.00',
    sent_at: '2026-12-21T11:00:00+00:00',
    paid_at: null,
    items: [],
};

afterEach(cleanup);

beforeEach(() => {
    vi.clearAllMocks();
    delete pageProps.errors;
});

describe('invoice form rules', () => {
    const valid = newInvoiceForm(source, '2026-12-21');

    it('makes a fresh version 4 UUID for each invoice it means to create', () => {
        const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;
        const [first, second] = [newIdempotencyKey(), newIdempotencyKey()];

        expect(first).toMatch(uuid);
        expect(second).toMatch(uuid);
        expect(second).not.toBe(first);
    });

    it('starts from the estimate and totals it the way the estimate does', () => {
        expect(invoiceSchema.safeParse(valid).success).toBe(true);
        // 150.00 + 10% + 10% + 7% of the 100.00 taxable.
        expect(invoiceTotals(valid)).toMatchObject({ total: 18700, balanceDue: 18700 });
    });

    it('takes what was paid off the balance, and refuses more than the total', () => {
        expect(invoiceTotals({ ...valid, amount_paid: '25.50' }).balanceDue).toBe(16150);
        expect(invoiceSchema.safeParse({ ...valid, amount_paid: '187.01' }).success).toBe(false);
    });

    it('accepts an informational line of zero quantity', () => {
        const [first] = valid.items;
        const line = { ...first!, quantity: '0', rate: '80' };

        expect(invoiceSchema.safeParse({ ...valid, items: [line] }).success).toBe(true);
    });

    it('sends blanks as zero and never the row keys', () => {
        const key = newIdempotencyKey();
        const payload = invoicePayload(valid, {
            claim_uuid: source.claim_uuid,
            estimate_uuid: source.estimate_uuid,
            idempotency_key: key,
        });

        expect(payload.amount_paid).toBe('0');
        expect(payload.items[0]).not.toHaveProperty('key');
        expect(payload.estimate_uuid).toBe(source.estimate_uuid);
        expect(payload.idempotency_key).toBe(key);
        expect(invoicePayload(draftInvoiceForm(detail), { updated_at: 'seen' })).toHaveProperty(
            'updated_at',
            'seen',
        );
    });
});

describe('invoice screens', () => {
    it('shows the balance and asks before marking it paid', () => {
        render(
            <InvoicesShow
                invoice={detail}
                canUpdate={false}
                canSend={false}
                canReopen
                canPay
                canCancel
                canDelete={false}
                canRestore={false}
                canViewClaim={false}
                canViewEstimate={false}
            />,
        );

        expect(screen.getByText('$162.00')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Mark as paid' }));
        expect(submitted).not.toHaveBeenCalled();
        expect(screen.getByRole('dialog', { name: 'Mark this invoice as paid?' })).toBeTruthy();
    });

    it('asks for a claim before showing a form, and says why one cannot be billed', () => {
        render(<InvoicesCreate claim={null} claimNotReady source={null} today="2026-12-21" />);

        expect(screen.getByText(/approve one of its estimates first/)).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Create invoice' })).toBeNull();
    });

    it('opens the draft filled from the estimate, with no structural violations', async () => {
        const { container } = render(
            <InvoicesCreate
                claim={{ value: source.claim_uuid, label: 'CLM-100' }}
                claimNotReady={false}
                source={source}
                today="2026-12-21"
            />,
        );

        expect(screen.getByDisplayValue('Drywall')).toBeTruthy();
        expect(screen.getByDisplayValue('Rosa Delgado')).toBeTruthy();
        expect(await a11yViolations(container)).toEqual([]);
    });
});

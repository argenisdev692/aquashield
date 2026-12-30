import { z } from 'zod';
import { hundredths, previewTotals } from '@/Modules/Estimates/schemas/totals';

/**
 * Mirrors `Modules\Invoices\Support\InvoiceValidation`; the server stays
 * authoritative. Amounts stay strings end to end: a float would round them.
 */
export const MAX_ITEMS = 300;

/** What one printed invoice can hold: `Invoice::MAX_DESCRIPTION_CHARS`. */
export const MAX_DESCRIPTION_CHARS = 100_000;

const DECIMAL = /^(\d+(\.\d{1,2})?|\.\d{1,2})$/;

const bounded = (max: number) => z.string().trim().max(max, `${max} characters maximum`);

/** Blank means zero; otherwise a number from 0 to `max`, up to two decimals. */
const amount = (max: number, message: string) =>
    z
        .string()
        .trim()
        .refine((value) => value === '' || (DECIMAL.test(value) && Number(value) <= max), message);

const percent = amount(100, 'Enter a percentage from 0 to 100, with up to two decimals');

const lineFigure = (message: string) =>
    z
        .string()
        .trim()
        .refine((value) => DECIMAL.test(value) && Number(value) <= 1_000_000, message);

const lineSchema = z.object({
    /** The row's identity in the form; it is not sent. */
    key: z.string(),
    service_date: z.string(),
    service_name: bounded(255).min(1, 'Enter the item name'),
    description: bounded(2000),
    unit: bounded(20).min(1, 'Enter the unit'),
    quantity: lineFigure('Enter a quantity from 0 to 1,000,000, up to two decimals'),
    rate: lineFigure('Enter a rate from 0 to 1,000,000, up to two decimals'),
    taxable: z.boolean(),
});

interface TotalsInput {
    items: readonly { quantity: string; rate: string; taxable: boolean }[];
    overhead_percent: string;
    profit_percent: string;
    tax_percent: string;
    amount_paid: string;
}

export const invoiceSchema = z
    .object({
        invoice_date: z.string().min(1, 'Enter the invoice date'),
        bill_to_name: bounded(255).min(1, 'Enter who is billed'),
        bill_to_address: bounded(1000).min(1, 'Enter the billing address'),
        bill_to_phone: bounded(20),
        bill_to_email: z.union([
            z.literal(''),
            z.email('Enter a valid email address').max(255, '255 characters maximum'),
        ]),
        date_received: z.string(),
        date_inspected: z.string(),
        date_entered: z.string(),
        price_list_code: bounded(50),
        notes: bounded(5000),
        overhead_percent: percent,
        profit_percent: percent,
        tax_percent: percent,
        amount_paid: amount(999999999.99, 'Enter an amount with up to two decimals and no commas'),
        items: z
            .array(lineSchema)
            .max(MAX_ITEMS, `An invoice holds up to ${MAX_ITEMS} lines`)
            .refine(
                (lines) =>
                    lines.reduce((sum, line) => sum + [...line.description].length, 0) <=
                    MAX_DESCRIPTION_CHARS,
                `The descriptions add up to over ${MAX_DESCRIPTION_CHARS.toLocaleString('en-US')} characters. Shorten some so the invoice can be printed.`,
            ),
    })
    .refine((data) => hundredths(data.amount_paid) <= invoiceTotals(data).total, {
        path: ['amount_paid'],
        message: 'The amount paid cannot exceed the total',
    });

export type InvoiceFormData = z.infer<typeof invoiceSchema>;

export type InvoiceLine = InvoiceFormData['items'][number];

/**
 * The estimate's money rules, without depreciation or a deductible. Typed on its
 * own: the schema calls it, so it cannot take the schema's inferred type.
 */
export function invoiceTotals(data: TotalsInput) {
    const totals = previewTotals(
        data.items.map((line) => ({
            quantity: line.quantity,
            unit_price: line.rate,
            depreciation: '',
            taxable: line.taxable,
        })),
        { ...data, deductible: '' },
    );
    const paid = hundredths(data.amount_paid);

    return { ...totals, paid, balanceDue: totals.total - paid };
}

/** "10.00" reads as "10" in an input. */
const trimZeros = (value: string): string => value.replace(/\.00$/, '');

export const blankLine = (key: string): InvoiceLine => ({
    key,
    service_date: '',
    service_name: '',
    description: '',
    unit: '',
    quantity: '1',
    rate: '',
    taxable: false,
});

type Detail = Modules.Invoices.Data.InvoiceDetailData;
type Source = Modules.Invoices.Data.InvoiceSourceData;

/** A new draft as the server proposes it: the estimate's lines and rates, the claim's customer. */
export function newInvoiceForm(source: Source, today: string): InvoiceFormData {
    return {
        invoice_date: today,
        bill_to_name: source.bill_to_name,
        bill_to_address: source.bill_to_address,
        bill_to_phone: source.bill_to_phone ?? '',
        bill_to_email: source.bill_to_email ?? '',
        date_received: '',
        date_inspected: '',
        date_entered: today,
        price_list_code: '',
        notes: '',
        overhead_percent: trimZeros(source.overhead_percent),
        profit_percent: trimZeros(source.profit_percent),
        tax_percent: trimZeros(source.tax_percent),
        amount_paid: '',
        items: source.items.map((item, index) => ({
            key: `source-${index}`,
            service_date: '',
            service_name: item.service_name,
            description: item.description ?? '',
            unit: item.unit,
            quantity: trimZeros(item.quantity),
            rate: item.rate,
            taxable: item.taxable,
        })),
    };
}

export function draftInvoiceForm(invoice: Detail): InvoiceFormData {
    return {
        invoice_date: invoice.summary.invoice_date,
        bill_to_name: invoice.summary.bill_to_name,
        bill_to_address: invoice.bill_to_address,
        bill_to_phone: invoice.bill_to_phone ?? '',
        bill_to_email: invoice.bill_to_email ?? '',
        date_received: invoice.date_received ?? '',
        date_inspected: invoice.date_inspected ?? '',
        date_entered: invoice.date_entered ?? '',
        price_list_code: invoice.price_list_code ?? '',
        notes: invoice.notes ?? '',
        overhead_percent: trimZeros(invoice.overhead_percent),
        profit_percent: trimZeros(invoice.profit_percent),
        tax_percent: trimZeros(invoice.tax_percent),
        amount_paid: Number(invoice.summary.amount_paid) === 0 ? '' : invoice.summary.amount_paid,
        items: invoice.items.map((item) => ({
            key: item.uuid,
            service_date: item.service_date ?? '',
            service_name: item.service_name,
            description: item.description ?? '',
            unit: item.unit,
            quantity: trimZeros(item.quantity),
            rate: item.rate,
            taxable: item.taxable,
        })),
    };
}

const orZero = (value: string): string => (value.trim() === '' ? '0' : value.trim());

export type InvoiceTarget =
    | { claim_uuid: string; estimate_uuid: string; idempotency_key: string }
    | { updated_at: string | null };

/**
 * A UUID (v4) for the one invoice a form means to create, sent again when it is
 * submitted again, so a retry after a lost answer cannot make a second invoice.
 * Not `crypto.randomUUID`: that needs a secure context, and a local site may be plain http.
 */
export function newIdempotencyKey(): string {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6]! & 0x0f) | 0x40;
    bytes[8] = (bytes[8]! & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

/** The request body. A blank amount is zero; the claim and estimate of a draft never change. */
export function invoicePayload<T extends InvoiceTarget>(data: InvoiceFormData, target: T) {
    return {
        ...target,
        invoice_date: data.invoice_date,
        bill_to_name: data.bill_to_name,
        bill_to_address: data.bill_to_address,
        bill_to_phone: data.bill_to_phone,
        bill_to_email: data.bill_to_email,
        date_received: data.date_received,
        date_inspected: data.date_inspected,
        date_entered: data.date_entered,
        price_list_code: data.price_list_code,
        notes: data.notes,
        overhead_percent: orZero(data.overhead_percent),
        profit_percent: orZero(data.profit_percent),
        tax_percent: orZero(data.tax_percent),
        amount_paid: orZero(data.amount_paid),
        items: data.items.map((line) => ({
            service_date: line.service_date,
            service_name: line.service_name,
            description: line.description,
            unit: line.unit,
            quantity: line.quantity,
            rate: line.rate,
            taxable: line.taxable,
        })),
    };
}

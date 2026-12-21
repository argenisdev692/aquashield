/** Copy, URLs and display rules the invoice screens share. No React, no network. */
import { formatIsoDate } from '@/lib/date';

export type Invoice = Modules.Invoices.Data.InvoiceData;
export type InvoiceDetail = Modules.Invoices.Data.InvoiceDetailData;
export type InvoiceStatus = Modules.Invoices.Enums.InvoiceStatus;

export const invoiceUrl = (uuid?: string, tail = ''): string =>
    uuid === undefined ? `/invoices${tail}` : `/invoices/${uuid}${tail}`;

export const STATUS_LABELS: Record<InvoiceStatus, string> = {
    draft: 'Draft',
    sent: 'Sent',
    paid: 'Paid',
    cancelled: 'Cancelled',
};

export const STATUS_OPTIONS = Object.entries(STATUS_LABELS).map(([value, label]) => ({
    value,
    label,
}));

export const isStatus = (value: string): value is InvoiceStatus =>
    Object.hasOwn(STATUS_LABELS, value);

export const isDraft = (invoice: Invoice): boolean =>
    invoice.status === 'draft' && invoice.deleted_at === null;

/** Nothing the other side owes or has paid is deleted. */
export const isDeletable = (invoice: Invoice): boolean =>
    (invoice.status === 'draft' || invoice.status === 'cancelled') && invoice.deleted_at === null;

/** A calendar date, with no time zone shift. */
export const day = (value: string | null): string =>
    formatIsoDate(value, 'en-US', { dateStyle: 'medium' });

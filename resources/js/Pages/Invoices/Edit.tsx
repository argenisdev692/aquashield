import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import InvoiceForm from '@/Modules/Invoices/components/InvoiceForm';
import { invoiceUrl, type InvoiceDetail } from '@/Modules/Invoices/definitions';

export default function InvoicesEdit({ invoice }: { invoice: InvoiceDetail }) {
    const { summary } = invoice;
    const title = `Edit invoice ${summary.number}`;

    return (
        <AppLayout
            title={title}
            breadcrumb={[
                { label: 'Invoices', href: invoiceUrl() },
                { label: summary.number, href: invoiceUrl(summary.uuid) },
                { label: 'Edit' },
            ]}
        >
            <Head title={title} />
            {/* Keyed: a newer version of the draft replaces what the form holds. */}
            <InvoiceForm key={`${summary.uuid}:${summary.updated_at}`} invoice={invoice} />
        </AppLayout>
    );
}

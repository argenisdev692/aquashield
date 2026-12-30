import { Head } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import InvoiceForm from '@/Modules/Invoices/components/InvoiceForm';
import { invoiceUrl, type InvoiceDetail } from '@/Modules/Invoices/definitions';

export default function InvoicesEdit({ invoice }: { invoice: InvoiceDetail }) {
    const { summary } = invoice;
    const title = `Edit invoice ${summary.number}`;
    const [reloads, setReloads] = useState(0);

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
            {/* Keyed by invoice, not by version: a refused save must keep what was typed. */}
            <InvoiceForm
                key={`${summary.uuid}:${reloads}`}
                invoice={invoice}
                onReload={() => setReloads((count) => count + 1)}
            />
        </AppLayout>
    );
}

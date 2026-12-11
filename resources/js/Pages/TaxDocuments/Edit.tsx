import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import W9Editor from '@/Modules/TaxDocuments/components/W9Editor';
import type { Payee, W9Form } from '@/Modules/TaxDocuments/definitions';

export default function TaxDocumentsEdit({ payee, form }: { payee: Payee; form: W9Form }) {
    const title = `Edit version ${form.version} · ${payee.display_name}`;

    return (
        <AppLayout title={title} subtitle="A draft can be changed until it is signed.">
            <Head title={title} />
            {/* Keyed: another draft must never inherit this one's values. */}
            <W9Editor key={form.uuid} payee={payee} draft={form} />
        </AppLayout>
    );
}

import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import W9Editor from '@/Modules/TaxDocuments/components/W9Editor';
import type { Payee } from '@/Modules/TaxDocuments/definitions';

export default function TaxDocumentsCreate({ payee }: { payee: Payee }) {
    const title = `New W-9 for ${payee.display_name}`;

    return (
        <AppLayout title={title} subtitle="Fill in what you have; the rest can wait until signing.">
            <Head title={title} />
            {/* Keyed: another payee must never inherit this one's draft. */}
            <W9Editor key={payee.uuid} payee={payee} />
        </AppLayout>
    );
}

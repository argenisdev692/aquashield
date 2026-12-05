import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogForm from '@/Modules/Catalogs/components/CatalogForm';
import { CLAIM_STATUSES as CATALOG } from '@/Modules/Catalogs/definitions';

export default function ClaimStatusesCreate() {
    const title = `New ${CATALOG.singular}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogForm catalog={CATALOG} />
        </AppLayout>
    );
}

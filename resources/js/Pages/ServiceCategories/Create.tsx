import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogForm from '@/Modules/Catalogs/components/CatalogForm';
import { SERVICE_CATEGORIES as CATALOG } from '@/Modules/Catalogs/definitions';

export default function ServiceCategoriesCreate() {
    const title = `New ${CATALOG.singular}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogForm catalog={CATALOG} />
        </AppLayout>
    );
}

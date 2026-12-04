import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogForm from '@/Modules/Catalogs/components/CatalogForm';
import { catalogName, PUBLIC_COMPANIES as CATALOG } from '@/Modules/Catalogs/definitions';

export default function PublicCompaniesEdit({
    publicCompany,
}: {
    publicCompany: Modules.PublicCompanies.Data.PublicCompanyDetailData;
}) {
    const title = `Edit ${catalogName(CATALOG, publicCompany.data)}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogForm catalog={CATALOG} record={publicCompany.data} />
        </AppLayout>
    );
}

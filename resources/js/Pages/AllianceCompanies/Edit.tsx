import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogForm from '@/Modules/Catalogs/components/CatalogForm';
import { catalogName, ALLIANCE_COMPANIES as CATALOG } from '@/Modules/Catalogs/definitions';

export default function AllianceCompaniesEdit({
    allianceCompany,
}: {
    allianceCompany: Modules.AllianceCompanies.Data.AllianceCompanyDetailData;
}) {
    const title = `Edit ${catalogName(CATALOG, allianceCompany.data)}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogForm catalog={CATALOG} record={allianceCompany.data} />
        </AppLayout>
    );
}

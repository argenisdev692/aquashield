import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogForm from '@/Modules/Catalogs/components/CatalogForm';
import { catalogName, INSURANCE_COMPANIES as CATALOG } from '@/Modules/Catalogs/definitions';

export default function InsuranceCompaniesEdit({
    company,
}: {
    company: Modules.InsuranceCompanies.Data.InsuranceCompanyDetailData;
}) {
    const title = `Edit ${catalogName(CATALOG, company.data)}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogForm catalog={CATALOG} record={company.data} />
        </AppLayout>
    );
}

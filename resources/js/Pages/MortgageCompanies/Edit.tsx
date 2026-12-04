import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogForm from '@/Modules/Catalogs/components/CatalogForm';
import { catalogName, MORTGAGE_COMPANIES as CATALOG } from '@/Modules/Catalogs/definitions';

export default function MortgageCompaniesEdit({
    mortgageCompany,
}: {
    mortgageCompany: Modules.MortgageCompanies.Data.MortgageCompanyDetailData;
}) {
    const title = `Edit ${catalogName(CATALOG, mortgageCompany.data)}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogForm catalog={CATALOG} record={mortgageCompany.data} />
        </AppLayout>
    );
}

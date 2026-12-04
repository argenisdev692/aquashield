import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogShow, { type CatalogShowProps } from '@/Modules/Catalogs/components/CatalogShow';
import { catalogName, MORTGAGE_COMPANIES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = CatalogShowProps & {
    mortgageCompany: Modules.MortgageCompanies.Data.MortgageCompanyDetailData;
};

export default function MortgageCompaniesShow({ mortgageCompany, ...props }: Props) {
    const title = catalogName(CATALOG, mortgageCompany.data);

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogShow catalog={CATALOG} record={mortgageCompany.data} {...props} />
        </AppLayout>
    );
}

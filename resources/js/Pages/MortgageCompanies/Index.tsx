import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogIndex, { type CatalogIndexProps } from '@/Modules/Catalogs/components/CatalogIndex';
import { MORTGAGE_COMPANIES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = Omit<CatalogIndexProps, 'records' | 'filters'> & {
    mortgageCompanies: Modules.MortgageCompanies.Data.MortgageCompanyCollectionData;
    filters: Modules.MortgageCompanies.Data.MortgageCompanyFilterData;
};

export default function MortgageCompaniesIndex({ mortgageCompanies, ...props }: Props) {
    return (
        <AppLayout title={CATALOG.title}>
            <Head title={CATALOG.title} />
            <CatalogIndex catalog={CATALOG} records={mortgageCompanies} {...props} />
        </AppLayout>
    );
}

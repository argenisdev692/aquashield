import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogIndex, { type CatalogIndexProps } from '@/Modules/Catalogs/components/CatalogIndex';
import { INSURANCE_COMPANIES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = Omit<CatalogIndexProps, 'records' | 'filters'> & {
    companies: Modules.InsuranceCompanies.Data.InsuranceCompanyCollectionData;
    filters: Modules.InsuranceCompanies.Data.InsuranceCompanyFilterData;
};

export default function InsuranceCompaniesIndex({ companies, ...props }: Props) {
    return (
        <AppLayout title={CATALOG.title}>
            <Head title={CATALOG.title} />
            <CatalogIndex catalog={CATALOG} records={companies} {...props} />
        </AppLayout>
    );
}

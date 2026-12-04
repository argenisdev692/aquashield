import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogIndex, { type CatalogIndexProps } from '@/Modules/Catalogs/components/CatalogIndex';
import { PUBLIC_COMPANIES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = Omit<CatalogIndexProps, 'records' | 'filters'> & {
    publicCompanies: Modules.PublicCompanies.Data.PublicCompanyCollectionData;
    filters: Modules.PublicCompanies.Data.PublicCompanyFilterData;
};

export default function PublicCompaniesIndex({ publicCompanies, ...props }: Props) {
    return (
        <AppLayout title={CATALOG.title}>
            <Head title={CATALOG.title} />
            <CatalogIndex catalog={CATALOG} records={publicCompanies} {...props} />
        </AppLayout>
    );
}

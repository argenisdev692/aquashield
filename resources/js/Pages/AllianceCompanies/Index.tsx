import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogIndex, { type CatalogIndexProps } from '@/Modules/Catalogs/components/CatalogIndex';
import { ALLIANCE_COMPANIES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = Omit<CatalogIndexProps, 'records' | 'filters'> & {
    allianceCompanies: Modules.AllianceCompanies.Data.AllianceCompanyCollectionData;
    filters: Modules.AllianceCompanies.Data.AllianceCompanyFilterData;
};

export default function AllianceCompaniesIndex({ allianceCompanies, ...props }: Props) {
    return (
        <AppLayout title={CATALOG.title}>
            <Head title={CATALOG.title} />
            <CatalogIndex catalog={CATALOG} records={allianceCompanies} {...props} />
        </AppLayout>
    );
}

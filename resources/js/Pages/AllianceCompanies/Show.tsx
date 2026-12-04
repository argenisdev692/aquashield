import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogShow, { type CatalogShowProps } from '@/Modules/Catalogs/components/CatalogShow';
import { catalogName, ALLIANCE_COMPANIES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = CatalogShowProps & {
    allianceCompany: Modules.AllianceCompanies.Data.AllianceCompanyDetailData;
};

export default function AllianceCompaniesShow({ allianceCompany, ...props }: Props) {
    const title = catalogName(CATALOG, allianceCompany.data);

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogShow catalog={CATALOG} record={allianceCompany.data} {...props} />
        </AppLayout>
    );
}

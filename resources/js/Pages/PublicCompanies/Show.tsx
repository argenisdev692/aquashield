import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogShow, { type CatalogShowProps } from '@/Modules/Catalogs/components/CatalogShow';
import { catalogName, PUBLIC_COMPANIES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = CatalogShowProps & {
    publicCompany: Modules.PublicCompanies.Data.PublicCompanyDetailData;
};

export default function PublicCompaniesShow({ publicCompany, ...props }: Props) {
    const title = catalogName(CATALOG, publicCompany.data);

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogShow catalog={CATALOG} record={publicCompany.data} {...props} />
        </AppLayout>
    );
}

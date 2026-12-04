import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogShow, { type CatalogShowProps } from '@/Modules/Catalogs/components/CatalogShow';
import { catalogName, INSURANCE_COMPANIES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = CatalogShowProps & {
    company: Modules.InsuranceCompanies.Data.InsuranceCompanyDetailData;
};

export default function InsuranceCompaniesShow({ company, ...props }: Props) {
    const title = catalogName(CATALOG, company.data);

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogShow catalog={CATALOG} record={company.data} {...props} />
        </AppLayout>
    );
}

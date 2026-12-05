import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogIndex, { type CatalogIndexProps } from '@/Modules/Catalogs/components/CatalogIndex';
import { EMAIL_DATA as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = Omit<CatalogIndexProps, 'records' | 'filters'> & {
    emailRecords: Modules.EmailData.Data.EmailDataCollectionData;
    filters: Modules.EmailData.Data.EmailDataFilterData;
};

export default function EmailDataIndex({ emailRecords, ...props }: Props) {
    return (
        <AppLayout title={CATALOG.title}>
            <Head title={CATALOG.title} />
            <CatalogIndex catalog={CATALOG} records={emailRecords} {...props} />
        </AppLayout>
    );
}

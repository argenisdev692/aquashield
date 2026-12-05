import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogIndex, { type CatalogIndexProps } from '@/Modules/Catalogs/components/CatalogIndex';
import { CLAIM_STATUSES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = Omit<CatalogIndexProps, 'records' | 'filters'> & {
    claimStatuses: Modules.ClaimStatuses.Data.ClaimStatusCollectionData;
    filters: Modules.ClaimStatuses.Data.ClaimStatusFilterData;
};

export default function ClaimStatusesIndex({ claimStatuses, ...props }: Props) {
    return (
        <AppLayout title={CATALOG.title}>
            <Head title={CATALOG.title} />
            <CatalogIndex catalog={CATALOG} records={claimStatuses} {...props} />
        </AppLayout>
    );
}

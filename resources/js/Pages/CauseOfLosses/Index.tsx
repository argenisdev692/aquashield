import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogIndex, { type CatalogIndexProps } from '@/Modules/Catalogs/components/CatalogIndex';
import { CAUSE_OF_LOSSES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = Omit<CatalogIndexProps, 'records' | 'filters'> & {
    causeOfLosses: Modules.CauseOfLosses.Data.CauseOfLossCollectionData;
    filters: Modules.CauseOfLosses.Data.CauseOfLossFilterData;
};

export default function CauseOfLossesIndex({ causeOfLosses, ...props }: Props) {
    return (
        <AppLayout title={CATALOG.title}>
            <Head title={CATALOG.title} />
            <CatalogIndex catalog={CATALOG} records={causeOfLosses} {...props} />
        </AppLayout>
    );
}
